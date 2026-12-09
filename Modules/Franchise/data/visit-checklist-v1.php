<?php

/**
 * My Bee franchise branch visit checklists.
 * Source of truth: MyBee_Franchise_Visit_Checklists.docx
 *
 * Template code: mybee_ops_v1 — snapshot this payload onto each visit at start.
 */
return [
    'code' => 'mybee_ops_v1',
    'version' => 1,
    'title_ar' => 'زيارات تقييم فروع الامتياز',
    'title_en' => 'Franchise branch evaluation visits',
    'groups' => [
        [
            'id' => 'champs',
            'title_ar' => 'قوائم شامبس',
            'title_en' => 'CHAMPS',
            'hint_ar' => 'إطار تشغيل العلامة: النظافة، الضيافة، دقة الطلب، الصيانة، جودة المنتج، وسرعة الخدمة.',
            'hint_en' => 'Brand operating frame: cleanliness, hospitality, accuracy, maintenance, product quality, and speed of service.',
            'lists' => [
                [
                    'id' => 'cleanliness',
                    'letter' => 'C',
                    'title_ar' => 'النظافة',
                    'title_en' => 'Cleanliness',
                    'items' => [
                        ['key' => 'cleanliness.tables', 'label_ar' => 'الطاولات والكراسي نظيفة وجاهزة قبل جلوس العميل التالي.', 'label_en' => 'Tables and chairs are clean and ready before the next guest sits.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'cleanliness.counter', 'label_ar' => 'الكاونتر ونقطة الاستلام نظيفان ومرتّبان.', 'label_en' => 'The counter and pickup point are clean and orderly.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'cleanliness.prep_surfaces', 'label_ar' => 'أسطح التحضير والأدوات نظيفة وفق جدول التنظيف.', 'label_en' => 'Prep surfaces and tools are clean per the cleaning schedule.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'cleanliness.restrooms', 'label_ar' => 'دورات المياه نظيفة والصابون ووسائل تجفيف اليدين متوفرة.', 'label_en' => 'Restrooms are clean; soap and hand-drying supplies are available.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'cleanliness.bins', 'label_ar' => 'حاويات النفايات ضمن سعتها والمنطقة المحيطة بها نظيفة.', 'label_en' => 'Waste bins are within capacity and the surrounding area is clean.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'hospitality',
                    'letter' => 'H',
                    'title_ar' => 'الضيافة',
                    'title_en' => 'Hospitality',
                    'items' => [
                        ['key' => 'hospitality.greet', 'label_ar' => 'يرحّب الموظف بالعميل ويوجّهه للجلوس أو الطلب أو الاستلام.', 'label_en' => 'The team greets the guest and directs them to sit, order, or pick up.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'hospitality.options', 'label_ar' => 'يشرح الموظف الخيارات والإضافات بوضوح عند السؤال.', 'label_en' => 'Options and add-ons are explained clearly when asked.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'hospitality.wait', 'label_ar' => 'يوضّح مدة الانتظار ويحدّث العميل إذا زادت.', 'label_en' => 'Wait time is stated and the guest is updated if it increases.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'سجّل مدة الانتظار المعلنة إن لزم.', 'note_hint_en' => 'Record the stated wait time if needed.'],
                        ['key' => 'hospitality.table_follow', 'label_ar' => 'يتابع فريق الصالة احتياج الطاولة بعد التقديم وفق أسلوب الخدمة.', 'label_en' => 'The dining team follows up after serving, per the service style.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'hospitality.complaint', 'label_ar' => 'يستمع للشكوى ويوضّح الإجراء ويصعّدها عند الحاجة.', 'label_en' => 'Complaints are heard, the action is explained, and they are escalated when needed.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'إن وُجدت شكوى: الإجراء والتصعيد.', 'note_hint_en' => 'If a complaint occurred: action and escalation.'],
                    ],
                ],
                [
                    'id' => 'accuracy',
                    'letter' => 'A',
                    'title_ar' => 'دقة الطلب',
                    'title_en' => 'Accuracy',
                    'items' => [
                        ['key' => 'accuracy.items', 'label_ar' => 'الأصناف والكميات المسجّلة تطابق طلب العميل.', 'label_en' => 'Recorded items and quantities match the guest order.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'accuracy.modifiers', 'label_ar' => 'وصلت الإضافات والحذف والملاحظات إلى المطبخ ونُفّذت.', 'label_en' => 'Add-ons, removals, and notes reached the kitchen and were executed.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'accuracy.sides', 'label_ar' => 'الأطباق الجانبية والمشروبات والصلصات المطلوبة موجودة.', 'label_en' => 'Requested sides, drinks, and sauces are present.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'accuracy.handoff', 'label_ar' => 'يُسلّم الطلب للطاولة أو لصاحب رقم الطلب الصحيح.', 'label_en' => 'The order is handed to the correct table or ticket holder.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'accuracy.invoice', 'label_ar' => 'تظهر التعديلات المتفق عليها في الطلب النهائي والفاتورة.', 'label_en' => 'Agreed changes appear on the final order and the invoice.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'maintenance',
                    'letter' => 'M',
                    'title_ar' => 'الصيانة',
                    'title_en' => 'Maintenance',
                    'items' => [
                        ['key' => 'maintenance.pos_test', 'label_ar' => 'الكاشير والطابعة وشاشة المطبخ تجتاز تجربة إرسال الطلب.', 'label_en' => 'POS, printer, and kitchen display pass an order-send test.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'maintenance.cook_cool', 'label_ar' => 'معدات الطهي والتبريد تعمل وأي إنذار ظاهر مسجّل.', 'label_en' => 'Cooking and refrigeration equipment work; any visible alarm is logged.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'سجّل الإنذار أو العطل الظاهر إن وُجد.', 'note_hint_en' => 'Log any visible alarm or fault.'],
                        ['key' => 'maintenance.hvac_light', 'label_ar' => 'الإضاءة والتكييف والتهوية تعمل في الصالة والمطبخ.', 'label_en' => 'Lighting, A/C, and ventilation work in dining and kitchen.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'maintenance.doors', 'label_ar' => 'الأبواب والمقابض تعمل والموقع خالٍ من تسرب ظاهر.', 'label_en' => 'Doors and handles work; the site has no visible leak.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'maintenance.open_faults', 'label_ar' => 'الأعطال المفتوحة لها مسؤول وموعد متابعة.', 'label_en' => 'Open faults have an owner and a follow-up date.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'المسؤول وموعد المتابعة لكل عطل مفتوح.', 'note_hint_en' => 'Owner and follow-up date for each open fault.'],
                    ],
                ],
                [
                    'id' => 'product',
                    'letter' => 'P',
                    'title_ar' => 'جودة المنتج',
                    'title_en' => 'Product quality',
                    'items' => [
                        ['key' => 'product.portion', 'label_ar' => 'وزن الحصة أو عدد مكوناتها يطابق بطاقة الصنف.', 'label_en' => 'Portion weight or component count matches the item card.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'الصنف والعينة إن فُحصت.', 'note_hint_en' => 'Item and sample if checked.'],
                        ['key' => 'product.taste', 'label_ar' => 'طعم العينة وقوامها يطابقان الوصفة المعتمدة.', 'label_en' => 'Sample taste and texture match the approved recipe.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'product.temp', 'label_ar' => 'حرارة التقديم تطابق مواصفة الصنف المعتمدة.', 'label_en' => 'Serve temperature matches the approved item spec.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'سجّل القراءة ومكان القياس.', 'note_hint_en' => 'Record the reading and where it was taken.'],
                        ['key' => 'product.plate', 'label_ar' => 'شكل التقديم وترتيب المكونات مطابقان للمرجع عند توفره.', 'label_en' => 'Presentation and component layout match the reference when available.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'product.packaging', 'label_ar' => 'تغليف الطلب الخارجي مناسب والعبوة سليمة ومغلقة.', 'label_en' => 'Off-premise packaging is suitable; the pack is intact and sealed.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'speed',
                    'letter' => 'S',
                    'title_ar' => 'سرعة الخدمة',
                    'title_en' => 'Speed of service',
                    'items' => [
                        ['key' => 'speed.greet_time', 'label_ar' => 'الوقت من وصول العميل إلى بدء خدمته ضمن الهدف المحدد.', 'label_en' => 'Time from guest arrival to start of service is within target.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'القراءة أو التقدير مقابل الهدف.', 'note_hint_en' => 'Reading or estimate versus target.'],
                        ['key' => 'speed.to_prep', 'label_ar' => 'الوقت من تأكيد الطلب إلى بدء التحضير ضمن الهدف.', 'label_en' => 'Time from order confirm to start of prep is within target.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'القراءة أو التقدير مقابل الهدف.', 'note_hint_en' => 'Reading or estimate versus target.'],
                        ['key' => 'speed.prep', 'label_ar' => 'وقت التحضير ضمن الهدف بحسب نوع الطلب وقناته.', 'label_en' => 'Prep time is within target for the order type and channel.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'نوع الطلب والقناة إن لزم.', 'note_hint_en' => 'Order type and channel if relevant.'],
                        ['key' => 'speed.handoff', 'label_ar' => 'الوقت من جاهزية الطلب إلى تسليمه ضمن الهدف.', 'label_en' => 'Time from ready-to-handoff is within target.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'القراءة أو التقدير مقابل الهدف.', 'note_hint_en' => 'Reading or estimate versus target.'],
                        ['key' => 'speed.delay', 'label_ar' => 'تُسجّل مرحلة التأخر وسببه إن كان معروفًا.', 'label_en' => 'The delay stage and cause are recorded when known.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'مرحلة التأخر والسبب إن وُجد.', 'note_hint_en' => 'Delay stage and cause if any.'],
                    ],
                ],
            ],
        ],
        [
            'id' => 'site_team',
            'title_ar' => 'قوائم الموقع والفريق',
            'title_en' => 'Site and team',
            'hint_ar' => 'من الواجهة إلى الصالة والفريق الظاهر للعميل.',
            'hint_en' => 'From the storefront through dining and the guest-facing team.',
            'lists' => [
                [
                    'id' => 'frontage',
                    'letter' => '',
                    'title_ar' => 'الواجهة والمدخل',
                    'title_en' => 'Frontage and entrance',
                    'items' => [
                        ['key' => 'frontage.sign', 'label_ar' => 'اللوحة الخارجية مضاءة عند تشغيلها وحروفها واضحة.', 'label_en' => 'The exterior sign is lit when it should be, with clear lettering.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'إن تعذّر التحقق نهاراً سجّل السبب.', 'note_hint_en' => 'If unverifiable in daylight, record why.'],
                        ['key' => 'frontage.entry_light', 'label_ar' => 'إضاءة المدخل ومسار الوصول تعمل.', 'label_en' => 'Entrance and approach lighting work.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'frontage.glass', 'label_ar' => 'زجاج الواجهة والباب نظيفان والمدخل سالك.', 'label_en' => 'Facade and door glass are clean; the entrance is clear.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'frontage.hours', 'label_ar' => 'ساعات العمل المعروضة تطابق ساعات الفرع الفعلية.', 'label_en' => 'Posted hours match the branch’s actual hours.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'frontage.offers', 'label_ar' => 'الملصقات والعروض الخارجية سارية ومعتمدة.', 'label_en' => 'Exterior posters and offers are current and approved.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'dining',
                    'letter' => '',
                    'title_ar' => 'الصالة والمرافق',
                    'title_en' => 'Dining and facilities',
                    'items' => [
                        ['key' => 'dining.temp', 'label_ar' => 'حرارة الصالة المقاسة ضمن النطاق الذي تحدده الإدارة.', 'label_en' => 'Measured dining temperature is within the range set by management.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'القراءة المقاسة ومكانها.', 'note_hint_en' => 'Measured reading and location.'],
                        ['key' => 'dining.furniture', 'label_ar' => 'الأثاث سليم وموزّع وفق ترتيب الصالة المعتمد.', 'label_en' => 'Furniture is sound and laid out to the approved floor plan.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'dining.aisles', 'label_ar' => 'ممرات الصالة سالكة ومنطقة الانتظار منظّمة.', 'label_en' => 'Aisles are clear and the waiting area is organized.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'dining.pickup', 'label_ar' => 'منطقة استلام الطلبات واضحة ومرتّبة.', 'label_en' => 'The pickup area is clear and orderly.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'dining.restroom_ref', 'label_ar' => 'حالة دورات المياه مثبتة باستخدام بند النظافة المعتمد.', 'label_en' => 'Restroom condition is confirmed using the approved cleanliness item.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'staff',
                    'letter' => '',
                    'title_ar' => 'الموظفون ومقدمو الخدمة',
                    'title_en' => 'Team and service staff',
                    'items' => [
                        ['key' => 'staff.uniform', 'label_ar' => 'الزي الموحد كامل ونظيف حسب دور الموظف.', 'label_en' => 'Uniform is complete and clean for the employee’s role.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'staff.grooming', 'label_ar' => 'المظهر والنظافة الشخصية يطابقان معيار العلامة.', 'label_en' => 'Appearance and personal hygiene match brand standard.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'staff.observed_team', 'label_ar' => 'المشرف يحدّد الفريق الذي تمت ملاحظته، الصالة أو المطبخ.', 'label_en' => 'The supervisor records which team was observed: dining or kitchen.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'حدّد الفريق الملاحَظ: صالة أو مطبخ.', 'note_hint_en' => 'Name the observed team: dining or kitchen.'],
                        ['key' => 'staff.complaint_owner', 'label_ar' => 'الموظف يعرف الشخص المسؤول عن معالجة الشكوى أو الاستثناء.', 'label_en' => 'The employee knows who owns complaint or exception handling.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'staff.greeting_ref', 'label_ar' => 'أسلوب استقبال الموظف يُقيّم باستخدام بند الضيافة المعتمد.', 'label_en' => 'Greeting style is assessed using the approved hospitality item.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
            ],
        ],
        [
            'id' => 'kitchen',
            'title_ar' => 'التشغيل الداخلي للمطبخ',
            'title_en' => 'Kitchen operations',
            'hint_ar' => 'زي المطبخ، نظافة المحطة، والالتزام أثناء التحضير.',
            'hint_en' => 'Kitchen dress, station hygiene, and prep discipline.',
            'lists' => [
                [
                    'id' => 'kitchen_grooming',
                    'letter' => '',
                    'title_ar' => 'الزي والنظافة الشخصية',
                    'title_en' => 'Dress and personal hygiene',
                    'items' => [
                        ['key' => 'kitchen_grooming.uniform', 'label_ar' => 'زي فريق المطبخ والمرايل نظيفة قبل مباشرة التحضير.', 'label_en' => 'Kitchen uniforms and aprons are clean before prep starts.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'kitchen_grooming.hair', 'label_ar' => 'الشعر مغطى في منطقة التحضير وفق معيار الفرع.', 'label_en' => 'Hair is covered in the prep area per branch standard.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'kitchen_grooming.handwash', 'label_ar' => 'الصابون ووسيلة التجفيف متوفران في نقطة غسل اليدين.', 'label_en' => 'Soap and drying are available at the hand-wash point.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'kitchen_grooming.wash_practice', 'label_ar' => 'يلتزم الفريق بغسل اليدين أثناء التحضير وفق الإجراء المعتمد.', 'label_en' => 'The team washes hands during prep per the approved procedure.', 'critical' => true, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'kitchen_station',
                    'letter' => '',
                    'title_ar' => 'نظافة المحطة والمعدات',
                    'title_en' => 'Station and equipment hygiene',
                    'items' => [
                        ['key' => 'kitchen_station.tools', 'label_ar' => 'المشرف يفحص نظافة الألواح والسكاكين ومقابض الثلاجات.', 'label_en' => 'The supervisor checks boards, knives, and fridge handles.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'kitchen_station.floors', 'label_ar' => 'الأرضيات وحاويات النفايات تنظّف حسب جدول الفرع.', 'label_en' => 'Floors and waste bins are cleaned per the branch schedule.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'kitchen_station.eod', 'label_ar' => 'يُوثّق تنظيف نهاية الوردية واسم منفّذه.', 'label_en' => 'End-of-shift cleaning is documented with the person who did it.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'اسم منفّذ التنظيف إن وُثّق.', 'note_hint_en' => 'Name of the person who cleaned, if recorded.'],
                        ['key' => 'kitchen_station.handover', 'label_ar' => 'المحطة مستوفية لقائمة التنظيف قبل تسليمها للوردية التالية.', 'label_en' => 'The station meets the cleaning list before handover to the next shift.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'kitchen_prep',
                    'letter' => '',
                    'title_ar' => 'الالتزام أثناء التحضير',
                    'title_en' => 'Prep discipline',
                    'items' => [
                        ['key' => 'kitchen_prep.separation', 'label_ar' => 'أدوات الطعام النيّ منفصلة عن أدوات الطعام الجاهز للأكل.', 'label_en' => 'Raw-food tools are separate from ready-to-eat tools.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'kitchen_prep.chemicals', 'label_ar' => 'المنظفات مخزّنة بعيدًا عن الأغذية.', 'label_en' => 'Chemicals are stored away from food.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'kitchen_prep.logs', 'label_ar' => 'تُراجع عينة من سجلات التشغيل وفق إجراء الفرع المعتمد.', 'label_en' => 'A sample of operating logs is reviewed per the approved procedure.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'نوع السجل الذي رُوجع.', 'note_hint_en' => 'Which log was sampled.'],
                        ['key' => 'kitchen_prep.critical', 'label_ar' => 'الملاحظة الحرجة لها إجراء تصحيح وفحص تحقق مسجّل.', 'label_en' => 'A critical finding has a recorded corrective action and verification check.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'الإجراء والتحقق إن وُجدت ملاحظة حرجة.', 'note_hint_en' => 'Action and verification if a critical finding exists.'],
                    ],
                ],
            ],
        ],
        [
            'id' => 'compliance',
            'title_ar' => 'الالتزام والتوريد والمتابعة',
            'title_en' => 'Compliance, supply, and follow-up',
            'hint_ar' => 'معايير العلامة، الخامات، ومعالجة نتائج الزيارات السابقة.',
            'hint_en' => 'Brand standards, ingredients, and previous-visit follow-up.',
            'lists' => [
                [
                    'id' => 'menu',
                    'letter' => '',
                    'title_ar' => 'المنتجات والمنيو المعتمد',
                    'title_en' => 'Approved products and menu',
                    'items' => [
                        ['key' => 'menu.names', 'label_ar' => 'أسماء الأصناف وصورها تطابق المنيو الذي اعتمده المانح.', 'label_en' => 'Item names and images match the grantor-approved menu.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'menu.changes', 'label_ar' => 'تغيير الصنف أو الوصفة أو العرض له اعتماد مسجّل حيث يلزم.', 'label_en' => 'Item, recipe, or display changes have recorded approval where required.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'مرجع الاعتماد إن وُجد تغيير.', 'note_hint_en' => 'Approval reference if a change exists.'],
                        ['key' => 'menu.86', 'label_ar' => 'الأصناف غير المتوفرة محدّثة في الكاشير وقنوات الطلب.', 'label_en' => 'Unavailable items are updated on POS and ordering channels.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'menu.sample', 'label_ar' => 'تراجع عينة من المنتج باستخدام وزن الحصة ومواصفات الجودة المعتمدة.', 'label_en' => 'A product sample is reviewed against portion weight and quality specs.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'الصنف الذي رُوجع.', 'note_hint_en' => 'Which item was sampled.'],
                        ['key' => 'menu.screens', 'label_ar' => 'شاشات العرض تحمل المحتوى المعتمد والصورة واضحة.', 'label_en' => 'Display screens carry approved content and a clear image.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'supply',
                    'letter' => '',
                    'title_ar' => 'المخزون والتوريد',
                    'title_en' => 'Inventory and supply',
                    'items' => [
                        ['key' => 'supply.source', 'label_ar' => 'مصدر عينة من الخامات المقيّدة يطابق قائمة الموردين المعتمدين.', 'label_en' => 'A sample of restricted ingredients matches the approved supplier list.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'الخامة والمورد إن فُحصت.', 'note_hint_en' => 'Ingredient and supplier if sampled.'],
                        ['key' => 'supply.doc', 'label_ar' => 'يمكن ربط الخامة المختارة بمستند الاستلام أو أمر التوريد.', 'label_en' => 'The sampled ingredient can be tied to a receipt or supply order.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'رقم المستند إن وُجد.', 'note_hint_en' => 'Document number if found.'],
                        ['key' => 'supply.qty', 'label_ar' => 'الكمية الفعلية في العينة تطابق الكمية المثبتة عند الاستلام.', 'label_en' => 'Physical sample quantity matches the quantity booked on receipt.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'supply.sub', 'label_ar' => 'البديل عن خامة تتطلب اعتمادًا له موافقة مسجّلة.', 'label_en' => 'A substitute that requires approval has recorded consent.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'الخامة البديلة والاعتماد.', 'note_hint_en' => 'Substitute and approval.'],
                        ['key' => 'supply.variance', 'label_ar' => 'فروقات الاستلام والهدر في العينات المفحوصة مسجّلة.', 'label_en' => 'Receipt variances and waste on sampled items are recorded.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'نوع الفرق أو الهدر إن وُجد.', 'note_hint_en' => 'Variance or waste if found.'],
                    ],
                ],
                [
                    'id' => 'followup',
                    'letter' => '',
                    'title_ar' => 'متابعة الزيارة السابقة',
                    'title_en' => 'Previous visit follow-up',
                    'items' => [
                        ['key' => 'followup.open_shown', 'label_ar' => 'تظهر البنود المفتوحة من الزيارة السابقة عند بدء الجولة.', 'label_en' => 'Open items from the previous visit appear at the start of the round.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'followup.on_site', 'label_ar' => 'تُفحص التصحيحات التي تتطلب تحققًا في الموقع.', 'label_en' => 'Corrections that require on-site verification are checked.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'نتيجة التحقق الميداني.', 'note_hint_en' => 'On-site verification outcome.'],
                        ['key' => 'followup.owner', 'label_ar' => 'الملاحظات القائمة لها مسؤول وموعد متابعة محدّثان.', 'label_en' => 'Open findings have an updated owner and follow-up date.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'المسؤول والموعد.', 'note_hint_en' => 'Owner and date.'],
                        ['key' => 'followup.repeat', 'label_ar' => 'تُربط الملاحظة التي تكررت بعد الإغلاق بسجلها السابق.', 'label_en' => 'A finding that recurred after close is linked to its prior record.', 'critical' => true, 'requires_note' => true, 'note_hint_ar' => 'مرجع الملاحظة السابقة إن تكررت.', 'note_hint_en' => 'Prior finding reference if it recurred.'],
                        ['key' => 'followup.critical_summary', 'label_ar' => 'تظهر البنود الحرجة المفتوحة في ملخص الزيارة.', 'label_en' => 'Open critical items appear in the visit summary.', 'critical' => true, 'requires_note' => false],
                    ],
                ],
            ],
        ],
        [
            'id' => 'extra',
            'title_ar' => 'بنود تشغيل إضافية',
            'title_en' => 'Additional operating items',
            'hint_ar' => 'أجهزة الدفع، قنوات الخدمة، والقيمة للعميل — تُفعَّل ضمن قالب الزيارة.',
            'hint_en' => 'Payments, service channels, and guest value — included in this visit template.',
            'lists' => [
                [
                    'id' => 'devices',
                    'letter' => '',
                    'title_ar' => 'الأجهزة والدفع',
                    'title_en' => 'Devices and payments',
                    'items' => [
                        ['key' => 'devices.pay', 'label_ar' => 'اختبار جهاز الدفع ضمن الإجراء المعتمد للفرع.', 'label_en' => 'Payment device is tested per the approved branch procedure.', 'critical' => true, 'requires_note' => false],
                        ['key' => 'devices.screens', 'label_ar' => 'فحص حالة الشاشات والأجهزة وتوثيق العطل عند ظهوره.', 'label_en' => 'Screens and devices are checked; any fault is documented.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'العطل الظاهر إن وُجد.', 'note_hint_en' => 'Visible fault if any.'],
                    ],
                ],
                [
                    'id' => 'channels',
                    'letter' => '',
                    'title_ar' => 'قنوات الخدمة',
                    'title_en' => 'Service channels',
                    'items' => [
                        ['key' => 'channels.pack', 'label_ar' => 'فحص تغليف الطلب لطلبات الاستلام والتوصيل.', 'label_en' => 'Packaging is checked for pickup and delivery orders.', 'critical' => false, 'requires_note' => false],
                        ['key' => 'channels.dine_in', 'label_ar' => 'فحص الطاولات للفرع الذي يقدم خدمة الصالة.', 'label_en' => 'Tables are checked for a branch that offers dine-in.', 'critical' => false, 'requires_note' => false],
                    ],
                ],
                [
                    'id' => 'value',
                    'letter' => '',
                    'title_ar' => 'القيمة للعميل',
                    'title_en' => 'Guest value',
                    'items' => [
                        ['key' => 'value.portion_price', 'label_ar' => 'مراجعة شكاوى متكررة عن حجم الحصة مقارنة بالسعر، وربطها بعينة من الأصناف.', 'label_en' => 'Review recurring complaints on portion versus price, tied to a sample of items.', 'critical' => false, 'requires_note' => true, 'note_hint_ar' => 'إن وُجدت شكوى متكررة: الصنف والملاحظة.', 'note_hint_en' => 'If a recurring complaint exists: item and note.'],
                    ],
                ],
            ],
        ],
    ],
];
