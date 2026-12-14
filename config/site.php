<?php

// The public pages that used to be assembled by _src/build.sh. Bodies live in
// resources/site/pages/<lang>/<page>.html and are wrapped in the head and footer
// partials of the same language (App\Support\SitePage). Titles and descriptions
// are copied unchanged from build.sh, except where prices were taken out.

return [
    'url' => env('SITE_URL', 'https://rehospace.com'),

    'whatsapp' => '255745814072',

    // Our profiles on other sites: shown as "Follow RehoSpace" on the blog and listed in the structured data (sameAs).
    'social' => [
        'facebook' => ['Facebook', 'fab fa-facebook-f', 'https://www.facebook.com/rehospace'],
        'instagram' => ['Instagram', 'fab fa-instagram', 'https://www.instagram.com/rehospace'],
        'tiktok' => ['TikTok', 'fab fa-tiktok', 'https://www.tiktok.com/@rehospace'],
        'youtube' => ['YouTube', 'fab fa-youtube', 'https://www.youtube.com/@rehospace'],
        'linkedin' => ['LinkedIn', 'fab fa-linkedin-in', 'https://www.linkedin.com/company/rehospace'],
        'pinterest' => ['Pinterest', 'fab fa-pinterest-p', 'https://www.pinterest.com/rehospace/'],
        'whatsapp' => ['WhatsApp Channel', 'fab fa-whatsapp', 'https://whatsapp.com/channel/0029VbE2mFq1iUxa3wzPfq24'],
    ],

    'pages' => [
        'en' => [
            'index' => ['Software Development Company in Tanzania | RehoSpace Enterprise',
                'RehoSpace Enterprise is a software development company in Morogoro, Tanzania, building custom software, web and mobile apps and business systems, and training young developers across Africa.'],
            'about' => ['About RehoSpace Enterprise | Software Company in Morogoro, Tanzania',
                'Software that helps Tanzanian businesses sell more and lose less: pharmacy, shop, daycare and bulk SMS systems from RehoSpace Enterprise in Morogoro.'],
            'products' => ['Pharmacy, POS, Daycare & Bulk SMS Software in Tanzania | RehoSpace',
                'Business software made in Tanzania: PillPointOne pharmacy management system, DaycareMIS daycare software, RehoPOS point of sale, PushSMS bulk SMS, RehoCare and a Real Estate Platform. Try free for 7 days, and download the offline apps free.'],
            'services' => ['Software Development Services in Tanzania | RehoSpace',
                'Custom software development in Tanzania and across Africa: business systems, web and mobile apps, AI and automation, M-Pesa and API integrations, websites, networking and technical support.'],
            'careers' => ['Software Development Training & Internships in Tanzania | RehoSpace',
                'Learn software development with RehoSpace in Morogoro or online. Hands-on courses, internships and field attachment on live products, mentorship and a path to tech jobs for young people in Tanzania and Africa.'],
            'agents' => ['Become an Agent | Sell RehoSpace Software in Tanzania | RehoSpace',
                'Become a RehoSpace agent: earn commission selling business systems, bulk SMS, websites, devices and setup to businesses near you, or start as an agent for one product such as PillPointOne. Free to join.'],
            'pillpointone-agents' => ['Become a PillPointOne Agent | Earn Monthly Commission | RehoSpace',
                'Join the PillPointOne agent network. Register pharmacies anywhere in Tanzania and earn 20% of every PillPointOne plan payment, for as long as the pharmacy keeps paying. No joining fee; open to anyone aged 18 or older.'],
            'contact' => ['Contact RehoSpace Enterprise | Software Company in Morogoro, Tanzania',
                'Talk to RehoSpace. Call or WhatsApp +255 745 814 072, email info@rehospace.com, or visit us at Kihonda Mizani, Morogoro. Book a free demo of any of our systems.'],
            'privacy' => ['Privacy Policy | RehoSpace Enterprise',
                'How RehoSpace Enterprise collects, uses and protects your information on rehospace.com and in the free RehoPOS and PillPointOne downloads, and how to have it deleted.'],
            'terms' => ['Terms of Use | RehoSpace Enterprise',
                'Terms for using rehospace.com and the RehoPOS and PillPointOne apps: free download, 7 free days, licences bought in the app, and your data.'],
            '404' => ['Page Not Found | RehoSpace Enterprise',
                'The page you are looking for could not be found on the RehoSpace Enterprise website.'],
        ],
        'sw' => [
            'index' => ['Kampuni ya Kutengeneza Software na Mifumo Tanzania | RehoSpace',
                'RehoSpace Enterprise ni kampuni ya kutengeneza software na mifumo ya biashara iliyopo Morogoro, Tanzania: programu maalum, apps za wavuti na simu, PillPointOne, RehoPOS na zaidi. Pia tunawafundisha vijana software development.'],
            'about' => ['Kuhusu RehoSpace Enterprise | Kampuni ya Software Morogoro, Tanzania',
                'Software inayosaidia biashara za Tanzania kuuza zaidi na kupoteza kidogo: mifumo ya duka la dawa, maduka, daycare na SMS kwa wingi kutoka RehoSpace Enterprise, Morogoro.'],
            'products' => ['Mifumo ya Duka la Dawa, POS, Daycare na SMS Tanzania | RehoSpace',
                'Software za biashara zilizotengenezwa Tanzania: PillPointOne mfumo wa duka la dawa, DaycareMIS mfumo wa daycare, RehoPOS mfumo wa mauzo, PushSMS kwa wingi, RehoCare na Jukwaa la Majengo na Viwanja. Jaribu bure siku 7, na pakua mifumo ya offline bure.'],
            'services' => ['Huduma za Kutengeneza Software na Mifumo Tanzania | RehoSpace',
                'Utengenezaji wa software maalum Tanzania na Afrika: mifumo ya biashara, apps za wavuti na simu, AI na automation, M-Pesa na API, tovuti, mitandao, Wi-Fi na msaada wa kiufundi.'],
            'careers' => ['Mafunzo ya Software Development, Field na Ajira kwa Vijana | RehoSpace',
                'Jifunze software development na RehoSpace Morogoro au mtandaoni. Kozi ya vitendo, mafunzo kwa vitendo (field) na internship kwenye mifumo halisi, mentorship na njia ya ajira ya teknolojia kwa vijana Tanzania na Afrika.'],
            'agents' => ['Kuwa Wakala | Uza Software za RehoSpace Tanzania | RehoSpace',
                'Kuwa wakala wa RehoSpace: pata kamisheni kwa kuuza mifumo ya biashara, SMS kwa wingi, tovuti, vifaa na huduma za kufunga mfumo kwa biashara za mtaani kwako, au anza kama wakala wa bidhaa moja kama PillPointOne. Kujiunga ni bure.'],
            'pillpointone-agents' => ['Kuwa Wakala wa PillPointOne | Kipato cha Kila Mwezi | RehoSpace',
                'Jiunge na mtandao wa mawakala wa PillPointOne. Sajili maduka ya dawa popote Tanzania na upate 20% ya kila malipo ya vifurushi vya PillPointOne, kila mwezi duka linapolipa. Hakuna ada ya kujiunga; umri miaka 18 au zaidi.'],
            'contact' => ['Wasiliana na RehoSpace Enterprise | Kampuni ya Software Morogoro',
                'Zungumza na RehoSpace. Piga au WhatsApp +255 745 814 072, barua pepe info@rehospace.com, au tutembelee Kihonda Mizani, Morogoro. Omba demo ya bure ya mfumo wowote wetu.'],
            'privacy' => ['Sera ya Faragha | RehoSpace Enterprise',
                'Jinsi RehoSpace Enterprise inavyochukua, kutumia na kulinda taarifa zako kwenye rehospace.com na kwenye upakuaji wa bure wa RehoPOS na PillPointOne, na jinsi ya kuzifuta.'],
            'terms' => ['Masharti ya Matumizi | RehoSpace Enterprise',
                'Masharti ya kutumia rehospace.com na mifumo ya RehoPOS na PillPointOne: kupakua bure, siku 7 za bure, leseni ndani ya mfumo, na taarifa zako.'],
        ],
    ],
];
