<?php

// Renamed "Learning & Leadership" category (URL /learning-leadership unchanged). Shared by the seeder and
// the 2026_12_11 data migration.
return [
    'title' => tx('Learning, Growth & Wellbeing', 'التعلم والنمو والرفاه الوظيفي'),
    'nav_title' => tx('Learning, Growth & Wellbeing', 'التعلم والنمو والرفاه الوظيفي'),
    'summary' => tx(
        'Training, business and executive coaching, and employee wellbeing programs that help people grow, lead and feel well at work.',
        'التدريب، والتوجيه للأعمال والقيادات التنفيذية، وبرامج رفاه الموظفين التي تساعد الأفراد على النمو والقيادة والشعور بالرفاه في العمل.'
    ),
    'hero' => [
        'eyebrow' => tx('Learning, Growth & Wellbeing', 'التعلم والنمو والرفاه الوظيفي'),
        'title' => tx('Develop the people who *drive your results*', 'طوّر الأفراد الذين *يصنعون نتائجك*'),
        'lead' => tx('Training that develops skills that drive growth, one-to-one coaching for owners, managers and leaders, and wellbeing programs for your whole workforce.', 'تدريب يطوّر المهارات التي تدفع النمو، وتوجيه فردي لأصحاب الأعمال والمديرين والقيادات، وبرامج رفاه لجميع موظفيك.'),
    ],
    'seo' => SEO(
        tx('Learning, Growth & Wellbeing: Training, Coaching & Employee Wellbeing', 'التعلم والنمو والرفاه الوظيفي: التدريب والتوجيه ورفاه الموظفين'),
        tx('Corporate training, business and executive coaching, and employee wellbeing programs with WAFA.', 'التدريب المؤسسي، والتوجيه للأعمال والقيادات التنفيذية، وبرامج رفاه الموظفين مع WAFA.'),
    ),
    'destinations' => B('cards', [
        'anchor' => 'learning-destinations', 'layout' => 'grid', 'background' => 'white',
        'eyebrow' => tx('Explore', 'استكشف'),
        'title' => tx('Three ways to *grow your people*', 'ثلاث طرق *لتنمية أفرادك*'),
        'items' => [
            ['icon' => 'graduation-cap', 'title' => tx('Training', 'التدريب'), 'text' => tx('Strategic HR management, leadership and team building, and soft skills — as customized in-house or online workshops.', 'الإدارة الاستراتيجية للموارد البشرية، والقيادة وبناء الفرق، والمهارات الشخصية، كورش عمل مخصّصة داخل المؤسسة أو عبر الإنترنت.'), 'link' => '/learning-leadership/training', 'link_label' => tx('Explore training', 'اكتشف التدريب')],
            ['icon' => 'compass', 'title' => tx('Business & Executive Coaching', 'التوجيه للأعمال والقيادات التنفيذية'), 'text' => tx('One-to-one coaching for business owners, managers and senior leaders.', 'توجيه فردي لأصحاب الأعمال والمديرين والقيادات التنفيذية.'), 'link' => '/business-executive-coaching', 'link_label' => tx('Explore coaching', 'اكتشف التوجيه')],
            ['icon' => 'sun-medium', 'title' => tx('Employee Wellbeing', 'رفاه الموظفين'), 'text' => tx('Wellbeing days, wellness activities, awareness sessions and balance programs.', 'أيام الرفاه وأنشطة العافية والجلسات التوعوية وبرامج التوازن.'), 'link' => '/employee-wellbeing', 'link_label' => tx('Explore wellbeing', 'اكتشف الرفاه')],
        ],
    ]),
];
