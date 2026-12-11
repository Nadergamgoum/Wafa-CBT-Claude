<?php

// Header item "Learning, Growth & Wellbeing": a service-category mega menu whose list shows exactly these
// three destinations (editable in Admin → Menus → Header navigation → Dropdown links).
return [
    'type' => 'category', 'target' => 'learning', 'enabled' => true,
    'label' => tx('Learning, Growth & Wellbeing', 'التعلم والنمو والرفاه الوظيفي'),
    'children' => [
        ['type' => 'url', 'target' => '/learning-leadership/training', 'enabled' => true, 'icon' => 'graduation-cap',
            'label' => tx('Training', 'التدريب'),
            'description' => tx('Developing skills that drive growth', 'تطوير مهارات تدفع النمو')],
        ['type' => 'url', 'target' => '/business-executive-coaching', 'enabled' => true, 'icon' => 'compass',
            'label' => tx('Business & Executive Coaching', 'التوجيه للأعمال والقيادات التنفيذية'),
            'description' => tx('One-to-one coaching for owners, managers and leaders', 'توجيه فردي لأصحاب الأعمال والمديرين والقيادات')],
        ['type' => 'url', 'target' => '/employee-wellbeing', 'enabled' => true, 'icon' => 'sun-medium',
            'label' => tx('Employee Wellbeing', 'رفاه الموظفين'),
            'description' => tx('Wellbeing days, activities and awareness programs', 'أيام الرفاه والأنشطة والبرامج التوعوية')],
    ],
];
