<?php

// "Business & Executive Coaching" hub (/business-executive-coaching): one navigation destination that
// introduces both coaching services and links to their existing pages (URLs unchanged). Wording stays
// conservative: no results, certifications, methodologies or success rates are claimed.
return [
    'key' => 'coaching', 'slug' => 'business-executive-coaching', 'template' => 'generic', 'parent_key' => 'learning', 'sort' => 8,
    'title' => tx('Business & Executive Coaching', 'التوجيه للأعمال والقيادات التنفيذية'),
    'intro' => tx(
        'One-to-one coaching for business owners, managers and senior leaders — structured time to think, decide and act on what matters most.',
        'توجيه فردي (كوتشينغ) لأصحاب الأعمال والمديرين والقيادات التنفيذية، يمنحهم وقتًا منظّمًا للتفكير واتخاذ القرار والعمل على ما يهمّ أكثر.'
    ),
    'seo' => SEO(
        tx('Business & Executive Coaching', 'التوجيه للأعمال والقيادات التنفيذية'),
        tx('Business coaching for owners and managers and executive coaching for senior leaders with WAFA — structured, one-to-one coaching around your goals.', 'توجيه للأعمال لأصحاب الأعمال والمديرين، وتوجيه تنفيذي للقيادات العليا مع WAFA؛ جلسات فردية منظّمة حول أهدافك.'),
        tx('business and executive coaching', 'التوجيه للأعمال والقيادات التنفيذية'),
    ),
    'sections' => [
        B('cards', [
            'layout' => 'grid', 'background' => 'white',
            'eyebrow' => tx('Two coaching services', 'خدمتان للتوجيه'),
            'title' => tx('Choose the coaching that *fits your role*', 'اختر التوجيه الذي *يناسب دورك*'),
            'lead' => tx('Both services are one-to-one and built around your goals. The difference is the focus: the business you run, or the way you lead.', 'كلتا الخدمتين فردية ومبنية حول أهدافك، والفرق في محور التركيز: العمل الذي تديره، أو الطريقة التي تقود بها.'),
            'items' => [
                ['icon' => 'trending-up', 'title' => tx('Business Coaching', 'التوجيه للأعمال'),
                    'text' => tx('For business owners and managers who want clearer priorities, better decisions and consistent progress towards their goals.', 'لأصحاب الأعمال والمديرين الذين يسعون إلى أولويات أوضح وقرارات أفضل وتقدّم مستمر نحو أهدافهم.'),
                    'link' => '/learning-leadership/business-coaching', 'link_label' => tx('Explore business coaching', 'اكتشف التوجيه للأعمال')],
                ['icon' => 'compass', 'title' => tx('Executive Coaching', 'التوجيه التنفيذي'),
                    'text' => tx('For senior leaders navigating complex decisions, larger responsibilities and change.', 'للقيادات العليا التي تتعامل مع قرارات معقدة ومسؤوليات أكبر ومراحل تغيير.'),
                    'link' => '/learning-leadership/executive-coaching', 'link_label' => tx('Explore executive coaching', 'اكتشف التوجيه التنفيذي')],
            ],
        ]),
        B('accordion', [
            'background' => 'mist',
            'eyebrow' => tx('Which is right for you?', 'أيهما يناسبك؟'),
            'title' => tx('Typical *focus areas*', 'مجالات *التركيز* المعتادة'),
            'lead' => tx('Not sure where to start? A short conversation helps clarify which service suits your situation.', 'لست متأكدًا من أين تبدأ؟ تساعد محادثة قصيرة على تحديد الخدمة الأنسب لوضعك.'),
            'cta_label' => tx('Book an introductory conversation', 'احجز محادثة تعريفية'),
            'cta_link' => '/contact#contact-form',
            'items' => [
                ['title' => tx('Business coaching', 'التوجيه للأعمال'), 'text' => tx('For owners and managers responsible for results.', 'لأصحاب الأعمال والمديرين المسؤولين عن النتائج.'),
                    'points' => L(['Strategy and priorities', 'Business performance', 'Team and delegation', 'Systems and processes', 'Time and energy'], ['الاستراتيجية والأولويات', 'أداء العمل', 'الفريق والتفويض', 'الأنظمة والعمليات', 'الوقت والطاقة'])],
                ['title' => tx('Executive coaching', 'التوجيه التنفيذي'), 'text' => tx('For senior leaders and those stepping into larger roles.', 'للقيادات العليا ومن ينتقلون إلى أدوار أكبر.'),
                    'points' => L(['Strategic perspective', 'Decision-making', 'Influence and stakeholders', 'Leading change', 'Resilience'], ['المنظور الاستراتيجي', 'اتخاذ القرار', 'التأثير وأصحاب المصلحة', 'قيادة التغيير', 'المرونة'])],
            ],
        ]),
        B('process', [
            'layout' => 'cards', 'background' => 'white',
            'eyebrow' => tx('How coaching works', 'كيف يسير التوجيه'),
            'title' => tx('A structured, *one-to-one* relationship', 'علاقة *فردية* ومنظّمة'),
            'items' => [
                ['title' => tx('Introductory conversation', 'محادثة تعريفية'), 'text' => tx('Agree fit, expectations and confidentiality.', 'الاتفاق على الملاءمة والتوقعات والسرية.')],
                ['title' => tx('Goals', 'الأهداف'), 'text' => tx('Clarify what you want to work on.', 'توضيح ما تودّ العمل عليه.')],
                ['title' => tx('Regular sessions', 'جلسات منتظمة'), 'text' => tx('Focused on real situations you are facing.', 'تركّز على مواقف حقيقية تواجهها.')],
                ['title' => tx('Review', 'المراجعة'), 'text' => tx('Look back at progress and agree next steps.', 'مراجعة التقدّم والاتفاق على الخطوات التالية.')],
            ],
        ]),
        B('cta_band', [
            'layout' => 'dark',
            'eyebrow' => tx('Business & executive coaching', 'التوجيه للأعمال والقيادات التنفيذية'),
            'title' => tx('Start with a *conversation*', 'ابدأ *بمحادثة*'),
            'lead' => tx('Tell us about your role and what you would like to work on.', 'حدّثنا عن دورك وما تودّ العمل عليه.'),
            'cta_label' => tx('Talk to Our Experts', 'تحدّث إلى خبرائنا'),
            'cta_link' => '/contact#contact-form',
        ]),
    ],
];
