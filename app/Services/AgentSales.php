<?php

namespace App\Services;

use App\Models\AgentSale;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Customers agents bring to our own systems. The systems say who joined with which code and what they paid;
 * the commission is worked out here, at the rate in force now, and kept with the sale for good.
 */
class AgentSales
{
    /** A new account was opened with the agent's code: it shows among their clients. */
    public function joined(HubAgent $agent, string $product, ?string $name, ?string $phone): void
    {
        $mine = $phone ? Lead::where('hub_agent_id', $agent->id)->where('phone', $phone)->latest('id')->first() : null;
        if ($mine) {
            if (! $mine->product) {
                $mine->update(['product' => $product]);
            }

            return;
        }
        Lead::create(['source' => 'agent-app', 'business' => $name, 'phone' => $phone, 'product' => $product, 'status' => 'new',
            'hub_agent_id' => $agent->id, 'message' => 'Opened a '.AgentSale::PRODUCTS[$product][0].' account with agent code '.$agent->code]);
    }

    /** @param array{product: string, reference: string, customer: string, name?: ?string, phone?: ?string, what?: ?string, amount: int, at?: mixed} $d */
    public function paid(HubAgent $agent, array $d): AgentSale
    {
        return DB::transaction(function () use ($agent, $d) {
            // One at a time per agent, so the payment limit is counted right. Repeats of a payment change nothing.
            HubAgent::whereKey($agent->id)->lockForUpdate()->first();
            $sale = AgentSale::firstOrCreate(['product' => $d['product'], 'reference' => $d['reference']], [
                'hub_agent_id' => $agent->id, 'customer_ref' => $d['customer'], 'customer_name' => $d['name'] ?? null,
                'phone' => $d['phone'] ?? null, 'what' => $d['what'] ?? null, 'amount_tzs' => $d['amount'], 'happened_at' => $d['at'] ?? now(),
            ]);
            if (! $sale->wasRecentlyCreated) {
                return $sale;
            }

            [$mode, $percent] = HubAgent::rate($d['product'], $agent);
            // Cross-sale: the customer already used another RehoSpace product -> the lower cross-sale rate, if set
            if ($agent->kind !== 'customer' && self::isCrossSale($sale) && Setting::get('agents.cross', '') !== '') {
                [$mode, $percent] = ['cross', min($percent, max(0, min(100, (float) Setting::get('agents.cross'))))];
            }
            $amount = (int) floor($sale->amount_tzs * $percent / 100);
            $limit = self::limit();
            $count = AgentSale::where('hub_agent_id', $agent->id)->where('product', $sale->product)
                ->where('customer_ref', $sale->customer_ref)->whereNull('reversed_at')->count();
            $why = match (true) {
                $agent->status !== 'active' => 'paused',
                $sale->phone !== null && $sale->phone === $agent->subscriber?->phone => 'own',
                $limit > 0 && $count > $limit => 'limit',
                $amount <= 0 => 'no_rate',
                default => null,
            };
            if ($why) {
                $sale->update(['no_earning' => $why]);
            } else {
                Earning::create(['person_type' => 'agent', 'person_id' => $agent->id, 'agent_sale_id' => $sale->id,
                    'base_tzs' => $sale->amount_tzs, 'mode' => $mode, 'percent' => $percent, 'amount_tzs' => $amount, 'status' => 'owed']);
            }
            if ($sale->phone) {
                Lead::where('hub_agent_id', $agent->id)->where('phone', $sale->phone)->whereIn('status', ['new', 'contacted'])->update(['status' => 'won']);
            }
            AuditLog::record('agent.sale', $agent->code, ['sale' => $sale->id, 'product' => $sale->product, 'amount' => $sale->amount_tzs, 'earned' => $why ? 0 : $amount]);

            return $sale;
        });
    }

    /** The customer (by phone) had another of our products before this sale. */
    public static function isCrossSale(AgentSale $sale): bool
    {
        $customer = $sale->phone ? Customer::byPhone($sale->phone) : null;

        return $customer !== null && CustomerProduct::where('customer_id', $customer->id)
            ->where('product_key', '!=', $sale->product)->where('created_at', '<=', $sale->happened_at ?? now())->exists();
    }

    /** The payment was undone in the system. What was already paid out stays recorded. */
    public function reversed(string $product, string $reference): void
    {
        $sale = AgentSale::where('product', $product)->where('reference', $reference)->whereNull('reversed_at')->first();
        if ($sale) {
            $this->cancel($sale, 'reversed in '.$product);
        }
    }

    public function cancel(AgentSale $sale, string $why): bool
    {
        $sale->update(['reversed_at' => now()]);
        $n = Earning::where('agent_sale_id', $sale->id)->where('status', 'owed')->update(['status' => 'void']);
        AuditLog::record('agent.sale_cancelled', $sale->agent->code, ['sale' => $sale->id, 'why' => $why]);

        return $n > 0;
    }

    /** How many payments of one customer earn commission; 0 = every payment. */
    public static function limit(): int
    {
        return max(0, (int) Setting::get('agents.app_limit', 0));
    }
}
