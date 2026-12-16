<?php

if (! function_exists('hidden_section')) {
    /** A homepage section kept in the CMS but not shown on the website. */
    function hidden_section(array $section): array
    {
        $section['data']['visible'] = false;

        return $section;
    }
}

return [
    'title' => tx('Home', 'الرئيسية'),
    'seo' => SEO(
        tx('WAFA — Corporate Medical Insurance, Employee Benefits & People Solutions', 'WAFA — التأمين الطبي للشركات ومزايا الموظفين وحلول الموارد البشرية'),
        tx('Corporate medical insurance and employee health benefits, insurance brokerage, HR consulting, organizational development, training and coaching — integrated around your organization.', 'التأمين الطبي للشركات ومزايا الموظفين الصحية والوساطة التأمينية والاستشارات في الموارد البشرية والتطوير المؤسسي والتدريب والكوتشينغ، في منظومة متكاملة حول مؤسستك.'),
        tx('corporate medical insurance', 'التأمين الطبي للشركات'),
        tx('employee health benefits, insurance brokerage, HR consulting, corporate training', 'مزايا الموظفين الصحية, الوساطة التأمينية, استشارات الموارد البشرية, التدريب المؤسسي'),
    ),
    // Homepage order (Dec 2026 UX refinement): concise hero → three service categories (medical first)
    // → corporate medical insurance flagship → why WAFA → how we work → other services (tabs)
    // → insights → FAQ → contact. Earlier sections are kept below, hidden, so they can be re-enabled
    // from the CMS. No client names, logos or event photographs are used on the homepage.
    'sections' => [
        B('hero_home', [
            'eyebrow' => tx('Consulting, Brokerage, & Training', 'الاستشارات والوساطة التأمينية والتدريب'),
            'title' => tx("Protecting People.\n*Strengthening Businesses.*", "نحمي الأفراد.\n*ونمكّن المؤسسات.*"),
            'lead' => tx(
                'WAFA is a professional consultancy firm specializing in insurance brokerage and corporate medical insurance management, HR consulting, training and coaching — built on trust, collaboration and innovation.',
                'WAFA مؤسسة استشارية متخصصة في الوساطة التأمينية وإدارة التأمين الطبي للشركات واستشارات الموارد البشرية والتدريب والكوتشينغ، وتقوم على الثقة والتعاون والابتكار.'
            ),
            'cta_label' => tx('About WAFA', 'تعرّف على WAFA'),
            'cta_link' => '/about',
            'cta2_label' => tx('Request a medical insurance consultation', 'اطلب استشارة في التأمين الطبي'),
            'cta2_link' => '/contact?service=medical#contact-form',
            'note' => tx('Corporate medical insurance — our flagship service', 'التأمين الطبي للشركات — خدمتنا الرئيسية'),
            'note_link' => '/insurance/medical-insurance',
            'mission_title' => tx('Our mission', 'رسالتنا'),
            'mission' => tx(
                'Trusted, innovative solutions in insurance brokerage, HR consultancy and professional training that empower organizations and individuals.',
                'حلول موثوقة ومبتكرة في الوساطة التأمينية واستشارات الموارد البشرية والتدريب المهني، تمكّن المؤسسات والأفراد.'
            ),
            'vision_title' => tx('Our vision', 'رؤيتنا'),
            'vision' => tx(
                'To be the most trusted and innovative partner in Egypt connecting insurance, human resources and training.',
                'أن نكون الشريك الأكثر ثقة وابتكارًا في مصر، الذي يربط بين التأمين والموارد البشرية والتدريب.'
            ),
            'value_title' => tx('What you gain', 'ما تحصل عليه'),
            'value' => tx(
                'Organizations gain one partner for medical insurance, HR and development; employees gain dependable cover and room to grow.',
                'تحصل المؤسسات على شريك واحد للتأمين الطبي والموارد البشرية والتطوير، ويحصل الموظفون على تغطية يُعتمد عليها وفرص للنمو.'
            ),
            'art' => 'home-hero',
            'chips' => [
                ['icon' => 'heart-pulse', 'label' => tx('Corporate medical insurance', 'التأمين الطبي للشركات'), 'text' => tx('Structured, placed and managed', 'هيكلة وترتيب وإدارة')],
                ['icon' => 'shield-check', 'label' => tx('Life, auto & property', 'الحياة والمركبات والممتلكات'), 'text' => tx('Protection for people and assets', 'حماية للأفراد والأصول')],
                ['icon' => 'users', 'label' => tx('HR, training & coaching', 'الموارد البشرية والتدريب والكوتشينغ'), 'text' => tx('Stronger people and organizations', 'أفراد ومؤسسات أقوى')],
            ],
        ]),
        B('service_categories', [
            'anchor' => 'solutions',
            'background' => 'white',
            'eyebrow' => tx('Our solutions', 'حلولنا'),
            'title' => tx('Three areas of expertise. *One partner.*', 'ثلاثة مجالات خبرة. *وشريك واحد.*'),
            'lead' => tx('Start with corporate medical insurance, or with the area your organization needs most.', 'ابدأ بالتأمين الطبي للشركات، أو بالمجال الذي تحتاجه مؤسستك أكثر من غيره.'),
            'featured_badge' => tx('Our flagship service', 'خدمتنا الرئيسية'),
            'featured_title' => tx('Corporate Medical Insurance', 'التأمين الطبي للشركات'),
            'featured_text' => tx(
                'Program design, insurer comparison, claims, pre-approvals, reporting and renewals — managed with your HR team by one specialized team.',
                'تصميم البرنامج ومقارنة شركات التأمين والمطالبات والموافقات المسبقة والتقارير والتجديدات، يديرها فريق متخصص بالتنسيق مع فريق الموارد البشرية لديك.'
            ),
            'featured_link_label' => tx('Explore medical insurance', 'اكتشف التأمين الطبي'),
            'featured_link' => '/insurance/medical-insurance',
        ]),
        B('medical_spotlight', [
            'anchor' => 'medical-insurance',
            'art' => 'medical-detail',
            'eyebrow' => tx('Corporate Medical Insurance', 'التأمين الطبي للشركات'),
            'title' => tx("Better Coverage.\nBetter Care.\n*Better Employee Experience.*", "تغطية أفضل.\nرعاية أفضل.\n*وتجربة أفضل للموظفين.*"),
            'lead' => tx(
                'Corporate medical insurance management is at the heart of what we do. Our goal is to balance service quality and cost efficiency while maintaining a seamless experience for clients and employees.',
                'إدارة التأمين الطبي للشركات في صميم عملنا. هدفنا تحقيق التوازن بين جودة الخدمة وكفاءة التكلفة، مع الحفاظ على تجربة سلسة للعملاء والموظفين.'
            ),
            'body' => tx(
                'From program design and insurer negotiation to claims, approvals, reporting and renewals — one specialized team manages the program with you.',
                'من تصميم البرنامج والتفاوض مع شركات التأمين إلى المطالبات والموافقات والتقارير والتجديدات، يدير فريق متخصص البرنامج معك.'
            ),
            'card_title' => tx('Medical insurance management', 'إدارة التأمين الطبي'),
            'card_text' => tx('A dedicated Account Manager for day-to-day coordination and performance review.', 'مدير حساب مخصّص للتنسيق اليومي ومراجعة الأداء.'),
            'items' => [
                I('scan-search', tx('Program design', 'تصميم البرنامج'), tx('Medical programs designed around your workforce, priorities and budget.', 'برامج طبية مصمّمة وفق قوتك العاملة وأولوياتك وميزانيتك.')),
                I('scale', tx('Insurer comparison & negotiation', 'مقارنة شركات التأمين والتفاوض معها'), tx('Like-for-like comparison and negotiation with multiple insurance providers.', 'مقارنة متكافئة للعروض وتفاوض مع عدة شركات تأمين.')),
                I('file-check', tx('Claims administration', 'إدارة المطالبات'), tx('Claims administered and followed up with insurers and TPAs.', 'إدارة المطالبات ومتابعتها مع شركات التأمين وشركات إدارة النفقات الطبية.')),
                I('clipboard-check', tx('Pre-approvals', 'الموافقات المسبقة'), tx('Pre-approval requests coordinated with insurers and TPAs on your employees’ behalf.', 'تنسيق طلبات الموافقات المسبقة مع شركات التأمين وشركات إدارة النفقات الطبية نيابةً عن موظفيك.')),
                I('users-round', tx('HR coordination', 'التنسيق مع الموارد البشرية'), tx('Additions, deletions and day-to-day questions handled together with your HR team.', 'متابعة الإضافات والحذف والاستفسارات اليومية بالتعاون مع فريق الموارد البشرية.')),
                I('chart-column', tx('Analytics & reporting', 'التحليلات والتقارير'), tx('Regular analytical and financial reporting on your program.', 'تقارير تحليلية ومالية دورية عن برنامجك.')),
                I('refresh-cw', tx('Renewal management', 'إدارة التجديد'), tx('Policy implementation and renewals, reviewed and improved each year.', 'تنفيذ الوثيقة وإدارة تجديدها، مع مراجعتها وتحسينها كل عام.')),
                I('headset', tx('Account management', 'إدارة الحساب'), tx('A dedicated Account Manager: daily support by email, phone or WhatsApp and monthly reviews with HR.', 'مدير حساب مخصّص: دعم يومي عبر البريد الإلكتروني أو الهاتف أو واتساب، واجتماعات مراجعة شهرية مع الموارد البشرية.')),
            ],
            'cta_label' => tx('Request a consultation', 'اطلب استشارة'),
            'cta_link' => '/contact?service=medical#contact-form',
            'cta2_label' => tx('Request a policy review', 'اطلب مراجعة الوثيقة'),
            'cta2_link' => '/contact?service=medical#contact-form',
            'link_label' => tx('Explore corporate medical insurance', 'اكتشف التأمين الطبي للشركات'),
            'link' => '/insurance/medical-insurance',
        ]),
        B('pillars', [
            'anchor' => 'why-wafa',
            'layout' => 'numbers',
            'background' => 'white',
            'eyebrow' => tx('Why WAFA', 'لماذا WAFA'),
            'title' => tx('A partner who sees the *whole picture*', 'شريك يرى *الصورة كاملة*'),
            'items' => [
                I(null, tx('Expertise', 'الخبرة'), tx('Deep understanding of HR, insurance and business operations.', 'فهم عميق للموارد البشرية والتأمين وعمليات الأعمال.')),
                I(null, tx('Excellence', 'التميّز'), tx('Trainers and coaches with hands-on experience.', 'مدرّبون وكوتشز يتمتعون بخبرة عملية.')),
                I(null, tx('Tailored solutions', 'حلول مخصّصة'), tx('Tailored solutions for every industry and organization size.', 'حلول مخصّصة لكل قطاع ولكل حجم مؤسسة.')),
                I(null, tx('Partnership', 'الشراكة'), tx('Long-term partnerships built on trust and transparency.', 'شراكات طويلة الأمد مبنية على الثقة والشفافية.')),
            ],
        ]),
        B('process', [
            'anchor' => 'how-we-work',
            'layout' => 'timeline',
            'background' => 'ivory',
            'eyebrow' => tx('How we work', 'كيف نعمل'),
            'title' => tx('Five steps, *one partnership*', 'خمس خطوات، *وشراكة واحدة*'),
            'items' => [
                ['title' => tx('Understand', 'الفهم'), 'text' => tx('We listen first and learn how your organization works.', 'نستمع أولًا ونتعرّف على طريقة عمل مؤسستك.')],
                ['title' => tx('Assess', 'التقييم'), 'text' => tx('We review what is in place and where the gaps are.', 'نراجع الوضع القائم ونحدد الفجوات.')],
                ['title' => tx('Design', 'التصميم'), 'text' => tx('We shape solutions around your needs and budget.', 'نصمّم الحلول وفق احتياجاتك وميزانيتك.')],
                ['title' => tx('Implement', 'التنفيذ'), 'text' => tx('We put the solution in place with your team.', 'نطبّق الحل بالتعاون مع فريقك.')],
                ['title' => tx('Support & improve', 'الدعم والتحسين'), 'text' => tx('We stay available, review results and refine over time.', 'نبقى متاحين، ونراجع النتائج ونحسّنها بمرور الوقت.')],
            ],
        ]),
        B('experience', [
            'anchor' => 'services',
            'background' => 'white',
            'eyebrow' => tx('Beyond medical insurance', 'ما بعد التأمين الطبي'),
            'title' => tx('Complete support for your *people and organization*', 'دعم متكامل *لموظفيك ومؤسستك*'),
            'lead' => tx('Each service can be used on its own or alongside your medical insurance program.', 'يمكن الاستفادة من كل خدمة على حدة أو إلى جانب برنامج التأمين الطبي.'),
            'items' => [
                [
                    'icon' => 'shield-check',
                    'title' => tx('Life, auto & property insurance', 'التأمين على الحياة والمركبات والممتلكات'),
                    'text' => tx('Complete your organization’s protection — compared clearly and supported by the same team.', 'أكمل حماية مؤسستك، مع مقارنة واضحة ودعم من الفريق نفسه.'),
                    'points' => L(['Life Insurance', 'Auto Insurance', 'Property Insurance'], ['التأمين على الحياة', 'تأمين السيارات', 'تأمين الممتلكات']),
                    'link_label' => tx('Explore insurance solutions', 'اكتشف الحلول التأمينية'),
                    'link' => '/insurance',
                ],
                [
                    'icon' => 'briefcase',
                    'title' => tx('HR consulting & organizational development', 'استشارات الموارد البشرية والتطوير المؤسسي'),
                    'text' => tx('Efficient, compliant and people-focused HR systems, aligned with your business goals.', 'أنظمة موارد بشرية فعّالة وملتزمة بالأنظمة ومتمحورة حول الأفراد، ومتوائمة مع أهداف عملك.'),
                    'points' => L(
                        ['Organizational structure & HR policies', 'Performance & reward management', 'Employee engagement & retention plans', 'Compliance with labor law & social insurance'],
                        ['الهيكل التنظيمي وسياسات الموارد البشرية', 'إدارة الأداء والمكافآت', 'خطط انتماء الموظفين والاحتفاظ بهم', 'الالتزام بقانون العمل والتأمينات الاجتماعية']
                    ),
                    'link_label' => tx('Explore people & organization', 'اكتشف الأفراد والمؤسسة'),
                    'link' => '/people-organization',
                ],
                [
                    'icon' => 'graduation-cap',
                    'title' => tx('Training & coaching', 'التدريب والكوتشينغ'),
                    'text' => tx('Training programs that build confidence and team performance, plus business and executive coaching for leaders.', 'برامج تدريبية تبني الثقة وتعزّز أداء الفرق، إلى جانب كوتشينغ الأعمال والكوتشينغ التنفيذي للقادة.'),
                    'points' => L(
                        ['Customized in-house workshops', 'Online workshops', 'Business Coaching', 'Executive Coaching'],
                        ['ورش عمل مخصّصة داخل المؤسسة', 'ورش عمل عبر الإنترنت', 'كوتشينغ الأعمال', 'الكوتشينغ التنفيذي']
                    ),
                    'link_label' => tx('Explore learning & growth', 'اكتشف التعلّم والنمو'),
                    'link' => '/learning-leadership',
                ],
                [
                    'icon' => 'sun-medium',
                    'title' => tx('Employee wellbeing', 'رفاه الموظفين'),
                    'text' => tx(
                        'Wellbeing days, wellness activities and awareness programs designed around your workforce — complementing your medical insurance, HR and training initiatives.',
                        'أيام للرفاه وأنشطة للعافية وبرامج توعوية مصمّمة وفق قواك العاملة، تكمّل برامج التأمين الطبي والموارد البشرية والتدريب في مؤسستك.'
                    ),
                    'points' => L(
                        ['Wellbeing Days & Corporate Events', 'Employee Wellness Activities', 'Mental Health Awareness Sessions', 'Stress Management Workshops', 'Work-Life Balance Programs'],
                        ['أيام الرفاه والفعاليات المؤسسية', 'أنشطة العافية للموظفين', 'جلسات التوعية بالصحة النفسية', 'ورش عمل إدارة الضغوط', 'برامج التوازن بين العمل والحياة']
                    ),
                    'link_label' => tx('Explore employee wellbeing', 'اكتشف رفاه الموظفين'),
                    'link' => '/employee-wellbeing',
                ],
            ],
        ]),
        B('insights', [
            'anchor' => 'insights',
            'background' => 'ivory',
            'eyebrow' => tx('Insights', 'رؤى ومقالات'),
            'title' => tx('Ideas for better *benefits and people decisions*', 'أفكار لقرارات أفضل في *المزايا والموارد البشرية*'),
            'limit' => 3,
        ]),
        B('testimonials', ['background' => 'ivory', 'eyebrow' => tx('Client perspectives', 'آراء العملاء'), 'title' => tx('What our clients *say*', 'ماذا *يقول* عملاؤنا')]),
        B('faq', [
            'anchor' => 'faq',
            'source' => 'home',
            'background' => 'white',
            'eyebrow' => tx('FAQ', 'الأسئلة الشائعة'),
            'title' => tx('Frequently asked *questions*', '*الأسئلة* الشائعة'),
        ]),
        B('cta_band', [
            'layout' => 'contact',
            'eyebrow' => tx('Let’s talk', 'لنتحدث'),
            'title' => tx('Build a *healthier, stronger* organization', 'ابنِ مؤسسة *أكثر صحة وقوة*'),
            'lead' => tx('Tell us about your people and your priorities. We will help you find the right next step.', 'حدّثنا عن موظفيك وأولوياتك، وسنساعدك على تحديد الخطوة التالية المناسبة.'),
            'cta_label' => tx('Talk to Our Experts', 'تحدّث إلى خبرائنا'),
            'cta_link' => '/contact#contact-form',
        ]),

        // ---- Earlier homepage sections, kept hidden (re-enable from the CMS if needed) ----
        hidden_section(B('challenges', [
            'layout' => 'numbered',
            'background' => 'white',
            'eyebrow' => tx('Business challenges', 'تحديات الأعمال'),
            'title' => tx('The questions employers *bring to us*', 'الأسئلة التي *يطرحها علينا* أصحاب العمل'),
            'lead' => tx('Employee benefits sit where people, budgets and operations meet. These are the challenges we help organizations work through.', 'تقع مزايا الموظفين عند التقاء الأفراد والميزانيات والعمليات، وهذه أبرز التحديات التي نساعد المؤسسات على تجاوزها.'),
            'items' => [
                I(null, tx('Healthcare cost pressure', 'ضغط تكاليف الرعاية الصحية'), tx('How do we keep medical insurance sustainable without reducing the protection employees value?', 'كيف نحافظ على استدامة التأمين الطبي دون تقليص الحماية التي يقدّرها الموظفون؟')),
                I(null, tx('Policy administration', 'إدارة الوثيقة'), tx('How do we reduce the time HR spends on additions, deletions and follow-ups?', 'كيف نقلّص الوقت الذي يقضيه فريق الموارد البشرية في الإضافات والحذف والمتابعات؟')),
                I(null, tx('Employee understanding', 'فهم الموظفين للتغطية'), tx('How do we help employees understand — and actually use — their benefits?', 'كيف نساعد الموظفين على فهم مزاياهم والاستفادة منها فعليًا؟')),
                I(null, tx('Coordination', 'التنسيق'), tx('Who follows up with the insurer when approvals or claims become complicated?', 'من يتابع مع شركة التأمين عندما تتعقد الموافقات أو المطالبات؟')),
                I(null, tx('Employee experience', 'تجربة الموظفين'), tx('How do benefits contribute to the way people feel about working here?', 'كيف تسهم المزايا في شعور الأفراد تجاه العمل في المؤسسة؟')),
                I(null, tx('Benefits planning', 'تخطيط المزايا'), tx('How should our benefits evolve as the organization grows?', 'كيف يجب أن تتطور مزايانا مع نمو المؤسسة؟')),
            ],
        ])),
        hidden_section(B('process', [
            'layout' => 'timeline',
            'background' => 'ivory',
            'eyebrow' => tx('The medical insurance journey', 'رحلة التأمين الطبي'),
            'title' => tx('From understanding your needs to *continuous improvement*', 'من فهم احتياجاتك إلى *التحسين المستمر*'),
            'lead' => tx('A clear, structured journey that keeps your organization informed and in control at every step.', 'رحلة واضحة ومنظّمة تُبقي مؤسستك على اطلاع وتحكّم في كل خطوة.'),
            'items' => [
                ['title' => tx('Understand', 'الفهم'), 'text' => tx('Workforce, priorities and current cover.', 'القوى العاملة والأولويات والتغطية الحالية.')],
                ['title' => tx('Assess', 'التقييم'), 'text' => tx('Strengths, gaps and usage.', 'نقاط القوة والفجوات والاستخدام.')],
                ['title' => tx('Design', 'التصميم'), 'text' => tx('Benefits, categories and budget.', 'المزايا والفئات والميزانية.')],
                ['title' => tx('Compare', 'المقارنة'), 'text' => tx('Insurer proposals like-for-like.', 'عروض شركات التأمين بشكل متكافئ.')],
                ['title' => tx('Implement', 'التنفيذ'), 'text' => tx('Enrolment and communication.', 'التسجيل والتواصل.')],
                ['title' => tx('Manage', 'الإدارة'), 'text' => tx('Support for HR and employees.', 'دعم الموارد البشرية والموظفين.')],
                ['title' => tx('Optimize', 'التحسين'), 'text' => tx('Review and improve at renewal.', 'المراجعة والتحسين عند التجديد.')],
            ],
        ])),
        hidden_section(B('ecosystem', [
            'background' => 'white',
            'eyebrow' => tx('Health & benefits ecosystem', 'منظومة الصحة والمزايا'),
            'title' => tx('Everything connects to *your people*', 'كل شيء يرتبط *بموظفيك*'),
            'lead' => tx('Medical insurance, benefits, HR strategy and development all shape how people experience work. WAFA brings them together.', 'التأمين الطبي والمزايا واستراتيجية الموارد البشرية والتطوير كلها تشكّل تجربة الأفراد في العمل، و WAFA تجمعها في منظومة واحدة.'),
            'center_label' => tx('Your people', 'موظفوك'),
            'items' => [
                I('heart-pulse', tx('Medical insurance', 'التأمين الطبي'), tx('Reliable health protection for employees and their families.', 'حماية صحية موثوقة للموظفين وأسرهم.')),
                I('hand-heart', tx('Employee benefits', 'مزايا الموظفين'), tx('Life and other benefits that complete the package.', 'التأمين على الحياة ومزايا أخرى تكمل الحزمة.')),
                I('sun-medium', tx('Wellbeing', 'الرفاه'), tx('Awareness that helps people make the most of their cover.', 'توعية تساعد الأفراد على الاستفادة القصوى من تغطيتهم.')),
                I('briefcase', tx('HR strategy', 'استراتيجية الموارد البشرية'), tx('Policies, structures and rewards that fit together.', 'سياسات وهياكل ومكافآت متكاملة.')),
                I('graduation-cap', tx('Learning', 'التعلّم'), tx('Training that builds skills across the organization.', 'تدريب يبني المهارات على مستوى المؤسسة.')),
                I('compass', tx('Leadership', 'القيادة'), tx('Coaching for the people who lead others.', 'كوتشينغ لمن يقودون الآخرين.')),
            ],
        ])),
        hidden_section(B('insurance_lines', [
            'background' => 'mist',
            'eyebrow' => tx('Other insurance solutions', 'حلول تأمينية أخرى'),
            'title' => tx('Protection beyond *health*', 'حماية تتجاوز *الصحة*'),
            'lead' => tx('Complete your organization’s protection with life, auto and property insurance — compared clearly and supported by the same team.', 'أكمل حماية مؤسستك بالتأمين على الحياة والمركبات والممتلكات، مع مقارنة واضحة ودعم من الفريق نفسه.'),
            'cta_label' => tx('All insurance solutions', 'جميع الحلول التأمينية'),
            'cta_link' => '/insurance',
        ])),
        hidden_section(B('beyond', [
            'background' => 'ivory',
            'art' => 'beyond',
            'eyebrow' => tx('Beyond insurance', 'ما بعد التأمين'),
            'title' => tx('Stronger people. *Stronger organizations.*', 'أفراد أقوى. *ومؤسسات أقوى.*'),
            'lead' => tx('Protecting people is only part of the picture. We also help organizations structure, develop and lead them.', 'حماية الأفراد ليست سوى جزء من الصورة، فنحن نساعد المؤسسات أيضًا على تنظيمهم وتطويرهم وقيادتهم.'),
        ])),
        hidden_section(B('split_feature', [
            'background' => 'white',
            'image_side' => 'start',
            'art' => 'people',
            'eyebrow' => tx('People & organization', 'الأفراد والمؤسسة'),
            'title' => tx('HR systems and structures that *support growth*', 'أنظمة وهياكل للموارد البشرية *تدعم النمو*'),
            'body' => tx('We help businesses create efficient, compliant and people-focused HR systems, aligning human capital strategies with business goals to enhance performance and engagement.', 'نساعد الشركات على بناء أنظمة موارد بشرية فعّالة وملتزمة بالأنظمة ومتمحورة حول الأفراد، ونواءم استراتيجيات رأس المال البشري مع أهداف العمل لتعزيز الأداء والانتماء.'),
            'points' => L(
                ['Organizational structure & HR policies', 'Performance & reward management', 'Employee engagement & retention plans', 'Compliance with labor law & social insurance', 'HR process optimization & automation'],
                ['الهيكل التنظيمي وسياسات الموارد البشرية', 'إدارة الأداء والمكافآت', 'خطط انتماء الموظفين والاحتفاظ بهم', 'الالتزام بقانون العمل والتأمينات الاجتماعية', 'تحسين عمليات الموارد البشرية وأتمتتها']
            ),
            'aside_title' => tx('Connected to your benefits', 'مرتبط بمزايا موظفيك'),
            'aside_text' => tx('Benefits work best when they fit your structure, policies and people strategy.', 'تحقق المزايا أفضل النتائج عندما تتوافق مع هيكلك وسياساتك واستراتيجيتك للأفراد.'),
            'cta_label' => tx('Explore people & organization', 'اكتشف الأفراد والمؤسسة'),
            'cta_link' => '/people-organization',
        ])),
        hidden_section(B('programs', [
            'background' => 'mist',
            'eyebrow' => tx('Training & development', 'التدريب والتطوير'),
            'title' => tx('Developing skills that *drive growth*', 'تطوير مهارات *تدفع النمو*'),
            'lead' => tx('We design impactful training programs that inspire change, build confidence and strengthen team performance — delivered as customized in-house or online workshops.', 'نصمّم برامج تدريبية مؤثرة تُلهم التغيير وتبني الثقة وتعزّز أداء الفرق، وتُقدَّم كورش عمل مخصّصة داخل المؤسسة أو عبر الإنترنت.'),
            'limit' => 4,
        ])),
    ],
];
