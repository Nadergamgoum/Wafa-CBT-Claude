<?php

// Employee Wellbeing landing page (/employee-wellbeing). Used by ContentSeeder on fresh installs and by
// the 2026_12_11 data migration on existing databases. The five service-area titles are the
// client-approved English titles. No outcomes, statistics, qualifications or named programmes are
// claimed; mental-health sessions are presented as education and awareness only.
// Photos under "Wellbeing Days & Corporate Events" reuse genuine corporate engagement photos from the
// media library (no copies, no client name).
$photos = array_values(array_filter([
    M('eng-2') ? ['image' => M('eng-2'), 'caption' => tx('A structured participation game', 'لعبة مشاركة منظّمة')] : null,
    M('eng-4') ? ['image' => M('eng-4'), 'caption' => tx('Healthy competition between teams', 'منافسة صحية بين الفرق')] : null,
    M('eng-r') ? ['image' => M('eng-r'), 'caption' => tx('Unrolling a long paper strip together', 'فرد شريط ورقي طويل معًا')] : null,
    M('eng-6') ? ['image' => M('eng-6'), 'caption' => tx('Celebrating a completed challenge', 'الاحتفال بإنجاز أحد التحديات')] : null,
]));

return [
    'key' => 'wellbeing', 'slug' => 'employee-wellbeing', 'template' => 'generic', 'parent_key' => 'learning', 'sort' => 7,
    'title' => tx('Employee Wellbeing', 'رفاه الموظفين'),
    'intro' => tx(
        'Wellbeing days, wellness activities and awareness programs designed around your workforce — complementing your medical insurance, HR and training initiatives.',
        'أيام للرفاه وأنشطة للعافية وبرامج توعوية مصمّمة وفق قواك العاملة، تكمّل برامج التأمين الطبي والموارد البشرية والتدريب في مؤسستك.'
    ),
    'seo' => SEO(
        tx('Employee Wellbeing Programs & Corporate Wellbeing Days', 'برامج رفاه الموظفين وأيام الرفاه المؤسسية'),
        tx('Employee wellbeing by WAFA: wellbeing days and corporate events, employee wellness activities, mental health awareness sessions, stress management workshops and work-life balance programs.', 'رفاه الموظفين من WAFA: أيام الرفاه والفعاليات المؤسسية، وأنشطة العافية للموظفين، وجلسات التوعية بالصحة النفسية، وورش عمل إدارة الضغوط، وبرامج التوازن بين العمل والحياة.'),
        tx('employee wellbeing programs', 'برامج رفاه الموظفين'),
        tx('corporate wellbeing day, employee wellness activities, mental health awareness at work, stress management workshop, work-life balance', 'يوم الرفاه المؤسسي, أنشطة العافية للموظفين, التوعية بالصحة النفسية في العمل, ورشة إدارة الضغوط, التوازن بين العمل والحياة'),
    ),
    'sections' => [
        B('split_feature', [
            'background' => 'white', 'image_side' => 'end', 'art' => 'wellbeing',
            'eyebrow' => tx('Learning, Growth & Wellbeing', 'التعلم والنمو والرفاه الوظيفي'),
            'title' => tx('Wellbeing that is part of *how people work*', 'رفاه يصبح جزءًا من *طريقة العمل*'),
            'body' => tx(
                "Wellbeing is not a single event. It is built through regular, practical moments that help people look after their health, manage pressure and stay connected to their colleagues.\n\nWAFA designs wellbeing activities around your organization — your people, your working patterns and your priorities — and connects them with the medical insurance, HR and training support we already provide.",
                "الرفاه ليس حدثًا واحدًا، بل يُبنى من خلال لحظات عملية منتظمة تساعد الأفراد على الاهتمام بصحتهم وإدارة الضغوط والبقاء على تواصل مع زملائهم.\n\nتصمّم WAFA أنشطة الرفاه وفق مؤسستك وأفرادها وأنماط عملها وأولوياتها، وتربطها بما نقدّمه من دعم في التأمين الطبي والموارد البشرية والتدريب."
            ),
            'points' => L(
                ['Designed around your workforce and objectives', 'Delivered on-site or online', 'Connected to your medical insurance and HR programs', 'Clear, respectful and inclusive formats'],
                ['مصمّمة وفق قواك العاملة وأهدافك', 'تُقدَّم داخل المؤسسة أو عبر الإنترنت', 'مرتبطة ببرامج التأمين الطبي والموارد البشرية لديك', 'أساليب واضحة ومحترمة وشاملة للجميع']
            ),
            'cta_label' => tx('Plan a wellbeing program', 'خطّط لبرنامج رفاه'),
            'cta_link' => '/contact#contact-form',
        ]),
        B('service_areas', [
            'background' => 'mist',
            'anchor' => 'wellbeing-services',
            'nav_label' => tx('Services', 'الخدمات'),
            'eyebrow' => tx('Our wellbeing services', 'خدماتنا في الرفاه'),
            'title' => tx('Five ways to support *employee wellbeing*', 'خمس طرق لدعم *رفاه الموظفين*'),
            'lead' => tx('Choose one area or combine several into a year-round wellbeing calendar.', 'اختر مجالًا واحدًا أو اجمع عدة مجالات في رزنامة رفاه على مدار العام.'),
            'index_title' => tx('Wellbeing services', 'خدمات الرفاه'),
            'items' => [
                [
                    'enabled' => true, 'anchor' => 'wellbeing-days', 'icon' => 'calendar-days', 'art' => 'wb-events',
                    'image' => M('eng-5'), // not the engagement cover photo, which already appears on this page's engagement card
                    'title' => tx('Wellbeing Days & Corporate Events', 'أيام الرفاه والفعاليات المؤسسية'),
                    'summary' => tx('Dedicated days and corporate events that bring teams together around wellbeing, participation and shared experiences.', 'أيام وفعاليات مؤسسية مخصّصة تجمع الفرق حول الرفاه والمشاركة والتجارب المشتركة.'),
                    'points_title' => tx('What it can include', 'ما يمكن أن يتضمّنه'),
                    'points' => L(
                        ['Planning a wellbeing day or corporate event around your objectives', 'Structured group activities and team challenges', 'Short awareness talks on everyday wellbeing topics', 'Recognition moments and group reflection'],
                        ['تخطيط يوم رفاه أو فعالية مؤسسية وفق أهدافك', 'أنشطة جماعية منظّمة وتحديات للفرق', 'كلمات توعوية قصيرة حول موضوعات الرفاه اليومية', 'لحظات تكريم وتأمّل جماعي']
                    ),
                    'value_title' => tx('Why it matters', 'لماذا يهمّ'),
                    'value' => tx('A shared experience strengthens connection between colleagues and shows employees that their wellbeing matters to the organization.', 'تعزّز التجربة المشتركة التواصل بين الزملاء، وتُظهر للموظفين أن رفاههم محلّ اهتمام المؤسسة.'),
                    'photos' => $photos,
                    'cta_label' => tx('Plan a wellbeing day', 'خطّط ليوم رفاه'),
                    'cta_link' => '/contact#contact-form',
                ],
                [
                    'enabled' => true, 'anchor' => 'wellness-activities', 'icon' => 'activity', 'art' => 'wb-activities',
                    'title' => tx('Employee Wellness Activities', 'أنشطة العافية للموظفين'),
                    'summary' => tx('Regular, accessible activities that encourage healthy habits as part of the working week.', 'أنشطة منتظمة وسهلة المشاركة تشجّع العادات الصحية ضمن أسبوع العمل.'),
                    'points_title' => tx('What it can include', 'ما يمكن أن يتضمّنه'),
                    'points' => L(
                        ['Wellness campaigns and team challenges', 'Sessions on nutrition and daily wellness habits', 'Movement and active-break activities', 'Digital awareness materials for employees'],
                        ['حملات للعافية وتحديات للفرق', 'جلسات حول التغذية وعادات العافية اليومية', 'أنشطة للحركة وفترات استراحة نشطة', 'مواد توعوية رقمية للموظفين']
                    ),
                    'value_title' => tx('Why it matters', 'لماذا يهمّ'),
                    'value' => tx('Small, consistent activities make healthy habits easier to adopt and keep wellbeing visible throughout the year.', 'تجعل الأنشطة الصغيرة والمنتظمة تبنّي العادات الصحية أسهل، وتُبقي الرفاه حاضرًا على مدار العام.'),
                    'cta_label' => tx('Discuss wellness activities', 'ناقش أنشطة العافية'),
                    'cta_link' => '/contact#contact-form',
                ],
                [
                    'enabled' => true, 'anchor' => 'mental-health-awareness', 'icon' => 'heart-handshake', 'art' => 'wb-mental',
                    'title' => tx('Mental Health Awareness Sessions', 'جلسات التوعية بالصحة النفسية'),
                    'summary' => tx('Educational sessions that build understanding of mental health and wellbeing at work and encourage open, respectful conversations.', 'جلسات تثقيفية تعزّز فهم الصحة النفسية والرفاه في بيئة العمل، وتشجّع الحوار المفتوح والمحترم.'),
                    'points_title' => tx('Topics can include', 'قد تشمل الموضوعات'),
                    'points' => L(
                        ['Understanding common sources of pressure at work', 'Recognizing when a colleague may need support', 'Encouraging open and respectful conversations', 'Knowing where to find professional help'],
                        ['فهم مصادر الضغط الشائعة في العمل', 'ملاحظة متى قد يحتاج أحد الزملاء إلى الدعم', 'تشجيع الحوار المفتوح والمحترم', 'معرفة أين يمكن الحصول على المساعدة المتخصصة']
                    ),
                    'value_title' => tx('Why it matters', 'لماذا يهمّ'),
                    'value' => tx('A shared understanding helps managers and teams respond with empathy and know where to turn.', 'يساعد الفهم المشترك المديرين والفرق على التعامل بتعاطف ومعرفة الجهة التي يمكن اللجوء إليها.'),
                    'note' => tx('These are educational awareness sessions. They do not provide medical or psychological diagnosis, treatment or therapy. Anyone who needs clinical support should consult a qualified professional.', 'هذه جلسات توعوية تثقيفية، ولا تقدّم تشخيصًا أو علاجًا طبيًا أو نفسيًا. ومن يحتاج إلى دعم علاجي ينبغي أن يستشير مختصًا مؤهلًا.'),
                    'cta_label' => tx('Request an awareness session', 'اطلب جلسة توعوية'),
                    'cta_link' => '/contact#contact-form',
                ],
                [
                    'enabled' => true, 'anchor' => 'stress-management', 'icon' => 'gauge', 'art' => 'wb-stress',
                    'title' => tx('Stress Management Workshops', 'ورش عمل إدارة الضغوط'),
                    'summary' => tx('Practical workshops that help employees understand stress and practise everyday techniques to manage pressure.', 'ورش عمل عملية تساعد الموظفين على فهم الضغوط وممارسة أساليب يومية للتعامل معها.'),
                    'points_title' => tx('Workshops can cover', 'قد تتناول ورش العمل'),
                    'points' => L(
                        ['How stress affects focus, energy and relationships', 'Practical techniques for managing pressure', 'Planning and prioritization habits', 'Personal routines for rest and recovery'],
                        ['كيف تؤثر الضغوط في التركيز والطاقة والعلاقات', 'أساليب عملية للتعامل مع الضغط', 'عادات التخطيط وترتيب الأولويات', 'روتين شخصي للراحة واستعادة النشاط']
                    ),
                    'value_title' => tx('Why it matters', 'لماذا يهمّ'),
                    'value' => tx('Designed to give employees practical tools they can apply during demanding periods.', 'مصمّمة لتزويد الموظفين بأدوات عملية يمكنهم تطبيقها في الفترات المزدحمة.'),
                    'cta_label' => tx('Book a stress management workshop', 'احجز ورشة لإدارة الضغوط'),
                    'cta_link' => '/contact#contact-form',
                ],
                [
                    'enabled' => true, 'anchor' => 'work-life-balance', 'icon' => 'scale', 'art' => 'wb-balance',
                    'title' => tx('Work-Life Balance Programs', 'برامج التوازن بين العمل والحياة'),
                    'summary' => tx('Programs that help employees and managers build a more sustainable balance between work and personal life.', 'برامج تساعد الموظفين والمديرين على بناء توازن أكثر استدامة بين العمل والحياة الشخصية.'),
                    'points_title' => tx('What it can include', 'ما يمكن أن يتضمّنه'),
                    'points' => L(
                        ['Awareness sessions on balance, boundaries and time management', 'Guidance for managers on supporting balance in their teams', 'Input on workplace practices and HR policies that support balance'],
                        ['جلسات توعوية حول التوازن ووضع الحدود وإدارة الوقت', 'إرشاد للمديرين حول دعم التوازن في فرقهم', 'مقترحات حول ممارسات العمل وسياسات الموارد البشرية الداعمة للتوازن']
                    ),
                    'value_title' => tx('Why it matters', 'لماذا يهمّ'),
                    'value' => tx('Balance is closely connected to engagement and retention — areas WAFA also supports through HR consulting.', 'يرتبط التوازن ارتباطًا وثيقًا بالانتماء والاحتفاظ بالموظفين، وهما مجالان تدعمهما WAFA أيضًا من خلال استشارات الموارد البشرية.'),
                    'cta_label' => tx('Discuss a balance program', 'ناقش برنامجًا للتوازن'),
                    'cta_link' => '/contact#contact-form',
                ],
            ],
        ]),
        B('process', [
            'layout' => 'cards', 'background' => 'white',
            'eyebrow' => tx('How we work', 'كيف نعمل'),
            'title' => tx('From first conversation to a *wellbeing calendar*', 'من المحادثة الأولى إلى *رزنامة للرفاه*'),
            'items' => [
                ['title' => tx('Understand', 'الفهم'), 'text' => tx('Your workforce, working patterns and priorities.', 'قواك العاملة وأنماط العمل والأولويات.')],
                ['title' => tx('Design', 'التصميم'), 'text' => tx('A mix of activities and formats that fits your organization.', 'مزيج من الأنشطة وأساليب التقديم يناسب مؤسستك.')],
                ['title' => tx('Deliver', 'التنفيذ'), 'text' => tx('On-site days, workshops or online sessions.', 'أيام داخل المؤسسة أو ورش عمل أو جلسات عبر الإنترنت.')],
                ['title' => tx('Review', 'المراجعة'), 'text' => tx('Participant feedback and next steps agreed with you.', 'ملاحظات المشاركين والخطوات التالية بالاتفاق معك.')],
            ],
        ]),
        B('engagements', [
            'background' => 'ivory',
            'eyebrow' => tx('Corporate engagements', 'فعاليات الشركات'),
            'title' => tx('Team engagement *in practice*', 'التفاعل المؤسسي *على أرض الواقع*'),
            'lead' => tx('Interactive corporate sessions that strengthen participation, communication and trust within teams.', 'جلسات مؤسسية تفاعلية تعزّز المشاركة والتواصل والثقة داخل الفرق.'),
            'limit' => 3,
        ]),
        B('faq', [
            'source' => 'custom', 'background' => 'white',
            'eyebrow' => tx('FAQ', 'الأسئلة الشائعة'),
            'title' => tx('Employee wellbeing *questions*', '*أسئلة* حول رفاه الموظفين'),
            'items' => [
                ['q' => tx('Can wellbeing activities be delivered online?', 'هل يمكن تقديم أنشطة الرفاه عبر الإنترنت؟'), 'a' => tx('Yes. Many sessions can be delivered on-site or online; we agree the format with you based on your teams and locations.', 'نعم. يمكن تقديم كثير من الجلسات داخل المؤسسة أو عبر الإنترنت، ونتفق معك على الأسلوب وفق فرقك ومواقعها.')],
                ['q' => tx('Are mental health awareness sessions a form of therapy?', 'هل جلسات التوعية بالصحة النفسية نوع من العلاج؟'), 'a' => tx('No. They are educational awareness sessions and do not provide diagnosis, treatment or therapy. Anyone who needs clinical support should consult a qualified professional.', 'لا. هي جلسات توعوية تثقيفية ولا تقدّم تشخيصًا أو علاجًا. ومن يحتاج إلى دعم علاجي ينبغي أن يستشير مختصًا مؤهلًا.')],
                ['q' => tx('Can we combine several wellbeing services?', 'هل يمكن الجمع بين عدة خدمات للرفاه؟'), 'a' => tx('Yes. Services can be used individually or combined into a wellbeing calendar for the year.', 'نعم. يمكن الاستفادة من كل خدمة منفردة أو الجمع بينها في رزنامة رفاه على مدار العام.')],
                ['q' => tx('How does wellbeing connect with our medical insurance?', 'كيف يرتبط الرفاه بالتأمين الطبي لدينا؟'), 'a' => tx('Wellness and awareness activities complement the medical insurance program WAFA manages, and can be planned together with your HR team.', 'تكمّل أنشطة العافية والتوعية برنامج التأمين الطبي الذي تديره WAFA، ويمكن التخطيط لها بالتنسيق مع فريق الموارد البشرية لديك.')],
            ],
        ]),
        B('cta_band', [
            'layout' => 'contact',
            'eyebrow' => tx('Employee wellbeing', 'رفاه الموظفين'),
            'title' => tx('Let’s plan wellbeing *for your people*', 'لنخطط معًا لرفاه *موظفيك*'),
            'lead' => tx('Tell us about your teams and what you would like to achieve this year.', 'حدّثنا عن فرقك وما تودّ تحقيقه هذا العام.'),
            'cta_label' => tx('Talk to Our Experts', 'تحدّث إلى خبرائنا'),
            'cta_link' => '/contact#contact-form',
        ]),
    ],
];
