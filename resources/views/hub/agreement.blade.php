<!doctype html>
<html lang="{{ $p->agreement_lang }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>RehoSpace Partner: {{ $p->name }}</title>
<style>body{font:16px/1.6 Georgia,serif;max-width:760px;margin:24px auto;padding:0 16px;color:#111}.t{white-space:pre-line}.s{border-top:1px solid #999;margin-top:24px;padding-top:12px;font:13px/1.5 system-ui,sans-serif;word-break:break-all}</style></head>
<body><div class="t">{{ $p->agreement_text }}</div>
<div class="s">{{ $p->agreement_lang === 'en' ? 'Accepted by' : 'Imekubaliwa na' }} {{ $p->name }}, {{ $p->agreement_lang === 'en' ? 'with a code sent to' : 'kwa code iliyotumwa kwenye' }} +{{ $p->subscriber->phone }}{{ $p->agreed_at ? ', '.$p->agreed_at->timezone('Africa/Dar_es_Salaam')->format('d/m/Y H:i') : '' }}.<br>SHA-256: {{ $p->agreement_hash }}</div></body></html>
