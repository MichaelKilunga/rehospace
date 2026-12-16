<?php

namespace App\Support;

/**
 * GN 158C of 2026, the Electronic Transactions (Mandatory Electronic Payments for Specified Transactions) Order:
 * which payments must be electronic. The wording follows the nine items of its Schedule. Information, not legal advice.
 *
 * Each kind of payment answers directly ("is") or asks one more question ("ask"). Answers:
 * yes = listed in the Schedule, no = not listed, maybe = the Order does not say clearly.
 */
class PaymentRules
{
    public const SOURCE = 'https://www.tra.go.tz/images/uploads/acts/GN158C-THE_ELECTRONIC_TRANSACTIONS_%28MANDATORY_ELECTRONIC_PAYMENTS_FOR_SPECIFIED_TRANSACTIONS%29_ORDER%2C_2026-TGPA.pdf';

    /** The six months given to those who were already receiving these payments on 1 July 2026. */
    public const DEADLINE = '2026-12-31';

    /** key => [icon, Swahili, English, is|ask => [answer, schedule item, what to offer]] */
    public const KINDS = [
        'ada' => ['fa-school', 'Ada ya shule au chuo', 'School or college fees', 'ask' => [
            'awali' => ['Shule ya awali (chekechea, nursery)', 'Pre-primary school (nursery)', 'yes', 3, 'daycare'],
            'shule' => ['Msingi, sekondari au chuo', 'Primary, secondary or college', 'yes', 3, 'school'],
            'kituo' => ['Kituo cha kulea watoto tu, bila darasa la awali', 'Daycare only, without a pre-primary class', 'maybe', 3, 'daycare'],
        ]],
        'chakula' => ['fa-utensils', 'Hoteli, mgahawa au cafe', 'Hotel, restaurant or cafe', 'is' => ['yes', 5, 'food']],
        'kodi' => ['fa-house', 'Kodi, au kuuza nyumba, kiwanja au shamba', 'Rent, or selling a house, plot or farm', 'is' => ['yes', 7, 'custom']],
        'ukumbi' => ['fa-champagne-glasses', 'Ukumbi, gym, sinema au uwanja wa michezo', 'Event venue, gym, cinema or sports arena', 'is' => ['yes', 2, 'venue']],
        'mafuta' => ['fa-gas-pump', 'Kituo cha mafuta', 'Filling station', 'is' => ['yes', 2, 'custom']],
        'usafiri' => ['fa-bus', 'Usafiri au maegesho', 'Transport or parking', 'ask' => [
            'masafa' => ['Basi la masafa marefu, mwendokasi, treni, feri au ndege', 'Long-distance bus, rapid transit, train, ferry or air', 'yes', 1, 'custom'],
            'mtandao' => ['Teksi ya mtandaoni', 'Online taxi', 'yes', 1, 'custom'],
            'maegesho' => ['Maegesho ya magari', 'Parking', 'yes', 1, 'custom'],
            'daladala' => ['Daladala, bajaji au bodaboda ya mtaani', 'Local daladala, bajaji or bodaboda', 'no', null, 'ask'],
        ]],
        'utalii' => ['fa-binoculars', 'Huduma za utalii', 'Tourism services', 'is' => ['yes', 6, 'custom']],
        'magari' => ['fa-car', 'Kuuza magari', 'Selling motor vehicles', 'is' => ['yes', 8, 'custom']],
        'amcos' => ['fa-seedling', 'AMCOS au chama cha ushirika', 'AMCOS or cooperative union', 'is' => ['yes', 9, 'custom']],
        'duka' => ['fa-store', 'Duka la bidhaa', 'Shop', 'ask' => [
            'mall' => ['Liko ndani ya shopping mall', 'It is inside a shopping mall', 'yes', 2, 'shop'],
            'mtaa' => ['Liko mtaani au sokoni', 'It is on a street or in a market', 'no', null, 'shop'],
        ]],
        'dawa' => ['fa-prescription-bottle-medical', 'Duka la dawa', 'Pharmacy', 'ask' => [
            'mall' => ['Liko ndani ya shopping mall', 'It is inside a shopping mall', 'yes', 2, 'pharmacy'],
            'mtaa' => ['Liko mtaani', 'It is on a street', 'no', null, 'pharmacy'],
        ]],
        'nyingine' => ['fa-ellipsis', 'Nyingine', 'Something else', 'is' => ['maybe', null, 'custom']],
    ];

    /** What the Schedule item says, in plain words: [Swahili, English]. */
    public const ITEMS = [
        1 => ['Nauli, ada na tozo za mwendokasi, feri, madaraja, mabasi ya masafa marefu, teksi za mtandaoni, ndege, treni na maegesho', 'Fares, fees and tolls for rapid transit, ferries, bridges, long-distance buses, online taxis, air, rail and parking'],
        2 => ['Bidhaa au huduma kwenye shopping mall, gym, sinema, vituo vya mafuta, kumbi za mikutano na sherehe, viwanja vya michezo, na maonyesho ya kimataifa kama Saba Saba na Nane Nane', 'Goods or services in shopping malls, gyms, cinemas, filling stations, conference and event venues, sports arenas and international trade exhibitions such as Saba Saba and Nane Nane'],
        3 => ['Ada na michango ya masomo kwenye shule za awali, msingi, sekondari, vyuo na vyuo vikuu', 'Fees and contributions for education in pre-primary, primary and secondary schools, colleges and universities'],
        4 => ['Michango ya masomo kwenye vyuo na vyuo vikuu', 'Contributions for education in colleges and universities'],
        5 => ['Malazi, chakula na vinywaji kwenye hoteli, migahawa na cafe', 'Accommodation, food and drinks in hotels, restaurants and cafes'],
        6 => ['Huduma zinazohusu utalii', 'Tourism-related services'],
        7 => ['Kupangisha, kuuza au kununua jengo, kiwanja au shamba', 'Renting, selling or buying a building, plot or farm'],
        8 => ['Kuuza au kununua magari', 'Selling or buying motor vehicles'],
        9 => ['Shughuli za kilimo kupitia vyama vya ushirika na AMCOS kwa mazao ya kimkakati (pamba, korosho, kahawa, chai, mkonge, tumbaku), pembejeo na viuatilifu', 'Farming through cooperative unions and AMCOS for strategic crops (cotton, cashew, coffee, tea, sisal, tobacco), inputs and pesticides'],
    ];

    /**
     * The answer for a choice, or null while a question is still open or the choice is unknown.
     *
     * @return array{is: string, item: ?int, offer: string, label: array{0: string, 1: string}}|null
     */
    public static function answer(?string $kind, ?string $more = null): ?array
    {
        $k = self::KINDS[$kind ?? ''] ?? null;
        if (! $k) {
            return null;
        }
        if (isset($k['is'])) {
            return ['is' => $k['is'][0], 'item' => $k['is'][1], 'offer' => $k['is'][2], 'label' => [$k[1], $k[2]]];
        }
        $m = $k['ask'][$more ?? ''] ?? null;

        return $m ? ['is' => $m[2], 'item' => $m[3], 'offer' => $m[4], 'label' => [$m[0], $m[1]]] : null;
    }
}
