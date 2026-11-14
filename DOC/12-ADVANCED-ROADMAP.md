> **Current status reference:** This document preserves detailed notes about advanced feature ideas and scope boundaries. Use [DOC/23 — Master Roadmap](23-MASTER-ROADMAP.md) for the authoritative phase order and [DOC/24 — Master Task Tracker](24-MASTER-TASK-TRACKER.md) for each feature's current status. Do not infer that a feature is pending or complete from this historical backlog alone.

# 12. Advanced Roadmap

الميزات التالية مؤجلة لما بعد إطلاق MVP. لا تنفذ قبل اعتماد الأولوية والتفاصيل.

## University & Governorate Discovery
فلترة حسب الجامعة والمحافظة، مع Lookups موحدة وعلاقة College → University وCity → Governorate.

## Roommate Matching
سيناريوهان: مستخدم لديه شقة ويبحث عن شريك، ومستخدم يبحث عن شريك/سكن. يتطلب Roommate Profile مستقلًا عن Apartment Listing، مع الحالة والمدينة والجامعة والميزانية والتفضيلات التي يعتمدها المنتج، ثم طلب تواصل/Match وقواعد حظر وخصوصية وبلاغات.

## Apartment Videos
رفع فيديو بجانب الصور، تحديد حجم ومدة، Thumbnail، تخزين ومعالجة، ومراجعة المحتوى. مزود التخزين والتكلفة غير محددين.

## Area Map
خريطة محافظة/منطقة تعرض الخدمات والمعالم القريبة. تحتاج مزود خرائط ومصدر Places وتحديد الميزانية وسياسة الموقع.

## Viewing Appointments
المالك يحدد Availability Slots، والطالب/المستأجر يطلب موعدًا، ثم إشعار وقبول/رفض ومنع الحجز المزدوج. يضاف الإلغاء وإعادة الجدولة لاحقًا.

## Ratings Expansion
MVP: تقييم الشقة وفق أهلية المستخدم. لاحقًا: Owner Rating وListing/Ad Rating، مع منع التلاعب والإشراف على المراجعات.

## Apartment Comparison
موجودة في قائمة Advanced، لكن محضر الاجتماع يقول حذف المقارنة. لذلك Backlog فقط حتى اعتمادها مجددًا.

## Real Estate SaaS
مرحلة مستقلة تتطلب شركات وأعضاء وملكية إعلانات وصلاحيات وخطط/اشتراكات وفوترة وعزل بيانات الشركات. لا تضف Multi-tenancy الآن قبل تعريف نموذج العمل.

## Broker Collaboration
التعاون مع السمسار قابل للنقاش وليس Feature معتمدة. يلزم تحديد الدور والمسؤولية والشفافية والعمولة قبل التطوير.

## Payments & Monetization
الملاحظات تقول كل شيء مجاني أولًا وخصم 100% للمالك والمستأجر. لا تنفذ Payment Gateway أو عمولة أو تقييد رقم المالك بالدفع قبل توضيح السيناريو.
