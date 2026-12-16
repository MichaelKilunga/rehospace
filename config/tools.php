<?php

// The free tools at /tools and /sw/zana (switch "tools"). The sums are in public/js/tools.js.
// kind => [slug en, slug sw, icon, product it leads to, en => [...], sw => [...]]
// "text" holds the words the script needs.
return [
    'currencies' => ['TZS', 'KES', 'UGX', 'RWF'],

    'tools' => [
        'profit' => ['profit', 'faida', 'fa-coins', 'rehopos',
            'en' => ['name' => 'Product profit', 'for' => 'For any shop', 'title' => 'Profit Calculator: Cost, Price, Markup and Margin', 'desc' => 'Enter what you paid and what you sell for. See the profit, the markup and how many to sell each day to cover your costs.',
                'h1' => 'How much do you make on one item?', 'lead' => 'Enter the cost and the price. The answer appears as you type.',
                'offer' => ['RehoPOS does this for every sale', 'Today\'s profit is ready every evening, without a calculator.'],
                'text' => ['profit' => 'Profit on one', 'markup' => 'Markup on cost', 'margin' => 'Share of the price that is profit', 'cover' => 'Sell this many a day to cover costs', 'loss' => 'At this price you lose money on each one.', 'note' => 'Put transport in the cost too, or the profit will look bigger than it is.']],
            'sw' => ['name' => 'Faida ya bidhaa', 'for' => 'Kwa duka lolote', 'title' => 'Kikokotoo cha Faida: Bei ya Kununua, Kuuza na Asilimia', 'desc' => 'Weka ulichonunulia na unachouzia. Ona faida, asilimia, na idadi ya kuuza kwa siku ili kufidia matumizi.',
                'h1' => 'Bidhaa moja inakupa faida gani?', 'lead' => 'Weka bei ya kununua na ya kuuza. Jibu linatokea hapo hapo.',
                'offer' => ['RehoPOS inafanya hivi kwa kila mauzo', 'Faida ya leo iko tayari kila jioni, bila kikokotoo.'],
                'text' => ['profit' => 'Faida kwa moja', 'markup' => 'Umeongeza juu ya bei ya kununua', 'margin' => 'Sehemu ya bei ambayo ni faida', 'cover' => 'Uza hizi kwa siku kufidia matumizi', 'loss' => 'Kwa bei hii unapata hasara kwa kila moja.', 'note' => 'Weka na nauli ya mzigo kwenye bei ya kununua, la sivyo faida itaonekana kubwa kuliko ilivyo.']]],

        'receipt' => ['receipt-maker', 'risiti', 'fa-receipt', 'rehopos',
            'en' => ['name' => 'Receipt and invoice', 'for' => 'For everyone', 'title' => 'Free Receipt, Invoice and Proforma Maker', 'desc' => 'Make a receipt, invoice or proforma on your phone and send it on WhatsApp, save it as a picture or a PDF. Free, no sign-up.',
                'h1' => 'Make a receipt and send it on WhatsApp', 'lead' => 'Fill in the items. Send it as a message, a picture or a PDF.',
                'offer' => ['Tired of typing each one?', 'RehoPOS makes the receipt by itself when you sell, and keeps a copy.'],
                'text' => ['total' => 'TOTAL', 'paid' => 'Paid', 'due' => 'Balance', 'change' => 'Change', 'customer' => 'Customer', 'types' => ['receipt' => 'RECEIPT', 'invoice' => 'INVOICE', 'proforma' => 'PROFORMA INVOICE'], 'note' => 'This is your own receipt. It is not a TRA EFD receipt; if you must use an EFD, issue that one too.']],
            'sw' => ['name' => 'Risiti na ankara', 'for' => 'Kwa kila mtu', 'title' => 'Tengeneza Risiti, Ankara na Proforma Bure', 'desc' => 'Tengeneza risiti, ankara au proforma kwenye simu yako, uitume WhatsApp au uihifadhi kama picha au PDF. Bure, bila kujisajili.',
                'h1' => 'Tengeneza risiti, uitume WhatsApp', 'lead' => 'Jaza bidhaa. Itume kama ujumbe, picha au PDF.',
                'offer' => ['Umechoka kuandika kila moja?', 'RehoPOS inatoa risiti yenyewe ukiuza, na inabaki na nakala.'],
                'text' => ['total' => 'JUMLA', 'paid' => 'Amelipa', 'due' => 'Baki', 'change' => 'Chenji', 'customer' => 'Mteja', 'types' => ['receipt' => 'RISITI', 'invoice' => 'ANKARA', 'proforma' => 'PROFORMA'], 'note' => 'Hii ni risiti yako mwenyewe, sio risiti ya EFD ya TRA. Kama unatakiwa kutumia EFD, toa na hiyo pia.']]],

        'expiry' => ['expiry-loss', 'hasara-ya-expiry', 'fa-calendar-xmark', 'pillpointone',
            'en' => ['name' => 'Expiry loss', 'for' => 'For pharmacies and agro-dealers', 'title' => 'Expiry Loss Calculator for Pharmacies', 'desc' => 'See how much money is sitting in medicine that will not be sold before it expires, and how many you must sell each day.',
                'h1' => 'How much will expired stock cost you?', 'lead' => 'Enter the items close to expiry. See what will be left and what it is worth.',
                'offer' => ['PillPointOne warns you by itself', 'Every batch has its date, and you see what is close before it is a loss.'],
                'text' => ['total' => 'You may lose', 'item' => 'Item', 'left' => '{n} left, {m}. To finish, sell {d} a day', 'fine' => 'Will sell in time', 'note' => 'Sell these first, or ask the supplier early whether they take returns.', 'good' => 'At this pace everything sells before the date.']],
            'sw' => ['name' => 'Hasara ya expiry', 'for' => 'Kwa maduka ya dawa na pembejeo', 'title' => 'Kikokotoo cha Hasara ya Dawa Zinazoisha Muda', 'desc' => 'Ona pesa iliyo kwenye dawa ambazo hazitauzwa kabla ya kuisha muda, na ngapi uuze kwa siku.',
                'h1' => 'Dawa zinazoisha muda zitakugharimu kiasi gani?', 'lead' => 'Weka bidhaa zinazokaribia kuisha muda. Ona zitakazobaki na thamani yake.',
                'offer' => ['PillPointOne inakuonya yenyewe', 'Kila batch ina tarehe yake, unaona mapema kabla haijawa hasara.'],
                'text' => ['total' => 'Unaweza kupoteza', 'item' => 'Bidhaa', 'left' => 'Zitabaki {n}, {m}. Ili ziishe, uza {d} kwa siku', 'fine' => 'Zitaisha kwa wakati', 'note' => 'Ziuze hizi kwanza, au muulize msambazaji mapema kama anapokea zinazorudishwa.', 'good' => 'Kwa kasi hii zote zitauzwa kabla ya tarehe.']]],

        'tax' => ['presumptive-tax', 'kodi-ya-makadirio', 'fa-landmark', 'rehopos',
            'en' => ['name' => 'Presumptive tax', 'for' => 'For sole traders in Tanzania', 'title' => 'Presumptive Tax Estimate Tanzania 2026/27 (4% of Turnover)', 'desc' => 'Estimate presumptive income tax for a sole trader in Tanzania with sales between TZS 11 million and 200 million a year, at the 4% rate of the Finance Act 2026.',
                'h1' => 'Estimate your presumptive tax', 'lead' => 'For individuals in business with yearly sales over TZS 11 million and up to 200 million.',
                'offer' => ['Know your real sales', 'With RehoPOS the year\'s sales are already added up when you go to TRA.'],
                'text' => ['tax' => 'Tax for the year, estimate', 'turnover' => 'Sales in a year', 'month' => 'Put aside each month', 'below' => 'At TZS 11 million or less a year the amounts are different and depend on your records. Ask TRA for your figure.', 'above' => 'Above TZS 200 million a year, presumptive tax does not apply: you prepare accounts. Ask a tax adviser or TRA.', 'note' => 'An estimate for resident individuals, not companies. TRA decides the final figure.']],
            'sw' => ['name' => 'Kodi ya makadirio', 'for' => 'Kwa mfanyabiashara binafsi Tanzania', 'title' => 'Kadirio la Kodi ya Makadirio Tanzania 2026/27 (Asilimia 4 ya Mauzo)', 'desc' => 'Kadiria kodi ya mapato ya makadirio kwa mfanyabiashara mwenye mauzo ya zaidi ya TZS milioni 11 hadi milioni 200 kwa mwaka, kwa asilimia 4 ya Sheria ya Fedha 2026.',
                'h1' => 'Kadiria kodi yako ya makadirio', 'lead' => 'Kwa mtu binafsi anayefanya biashara, mwenye mauzo ya zaidi ya TZS milioni 11 hadi milioni 200 kwa mwaka.',
                'offer' => ['Jua mauzo yako halisi', 'Ukiwa na RehoPOS, mauzo ya mwaka mzima yako tayari unapoenda TRA.'],
                'text' => ['tax' => 'Kodi ya mwaka, kadirio', 'turnover' => 'Mauzo ya mwaka', 'month' => 'Weka pembeni kila mwezi', 'below' => 'Kwa mauzo ya TZS milioni 11 au chini kwa mwaka, viwango ni vingine na vinategemea kumbukumbu zako. Waulize TRA kiasi chako.', 'above' => 'Mauzo yakizidi TZS milioni 200 kwa mwaka, kodi ya makadirio haitumiki: unaandaa hesabu. Muulize mshauri wa kodi au TRA.', 'note' => 'Ni kadirio kwa mtu binafsi mkaazi, sio kampuni. TRA ndiyo inaamua kiasi cha mwisho.']]],

        'sms' => ['sms-cost', 'gharama-ya-sms', 'fa-comment-sms', 'pushsms',
            'en' => ['name' => 'SMS length and cost', 'for' => 'For schools, churches and shops', 'title' => 'SMS Length and Cost Calculator', 'desc' => 'Paste your message: see how many SMS it counts as, what makes it longer, and what it costs for all your people.',
                'h1' => 'How many SMS is your message?', 'lead' => 'One emoji can turn one SMS into two. Check before you send.',
                'offer' => ['Send it to everyone at once', 'PushSMS sends under your name, and unused credit never expires.'],
                'text' => ['parts' => 'SMS for each person', 'length' => 'Characters', 'all' => 'SMS for everyone', 'cost' => 'Total cost', 'long' => 'Cut it to 160 characters and it costs less.', 'odd' => 'These characters make it longer: {c}. Without them, one SMS holds 160 characters instead of 70.']],
            'sw' => ['name' => 'Urefu na gharama ya SMS', 'for' => 'Kwa shule, makanisa na maduka', 'title' => 'Kikokotoo cha Urefu na Gharama ya SMS', 'desc' => 'Bandika ujumbe wako uone unahesabika kama SMS ngapi, nini kinaurefusha, na gharama kwa watu wote.',
                'h1' => 'Ujumbe wako ni SMS ngapi?', 'lead' => 'Emoji moja inaweza kufanya SMS moja iwe mbili. Angalia kabla ya kutuma.',
                'offer' => ['Watumie wote kwa mara moja', 'PushSMS inatuma kwa jina lako, na salio lisilotumika haliishi muda.'],
                'text' => ['parts' => 'SMS kwa kila mtu', 'length' => 'Herufi', 'all' => 'SMS kwa wote', 'cost' => 'Gharama yote', 'long' => 'Ukiupunguza hadi herufi 160, gharama inashuka.', 'odd' => 'Alama hizi zinaurefusha: {c}. Bila hizo, SMS moja inabeba herufi 160 badala ya 70.']]],

        'fees' => ['fee-plan', 'ratiba-ya-ada', 'fa-calendar-check', 'daycare',
            'en' => ['name' => 'Fee payment plan', 'for' => 'For schools and parents', 'title' => 'School Fee Instalment Planner', 'desc' => 'Split a term\'s fees into instalments with dates, and send the plan to the parent on WhatsApp.',
                'h1' => 'Split the fees into instalments', 'lead' => 'Enter the fees and how many payments. Send the dates to the parent.',
                'offer' => ['Let the system remind parents', 'DaycareMIS keeps each balance and sends the reminder by SMS.'],
                'text' => ['deposit' => 'Pay now', 'total' => 'Total fees', 'hello' => 'Hello {n}, here is the fee payment plan:', 'note' => 'The last payment is what remains, so the plan adds up exactly.']],
            'sw' => ['name' => 'Ratiba ya ada', 'for' => 'Kwa shule na wazazi', 'title' => 'Ratiba ya Kulipa Ada kwa Awamu', 'desc' => 'Gawa ada ya muhula kwa awamu zenye tarehe, umtumie mzazi ratiba kwa WhatsApp.',
                'h1' => 'Gawa ada kwa awamu', 'lead' => 'Weka ada na idadi ya malipo. Mtumie mzazi tarehe zake.',
                'offer' => ['Mfumo umkumbushe mzazi', 'DaycareMIS inatunza kila deni na inatuma kumbusho kwa SMS.'],
                'text' => ['deposit' => 'Lipa sasa', 'total' => 'Ada yote', 'hello' => 'Habari {n}, hii ni ratiba ya malipo ya ada:', 'note' => 'Malipo ya mwisho ni kiasi kilichobaki, kwa hiyo jumla inatimia sawa.']]],
    ],
];
