# 8. Database Design — Logical Schema

> تصميم منطقي مبدئي للمراجعة قبل إنشاء Migrations. أسماء الحقول والعلاقات قابلة للتعديل بعد مطابقة Flutter. لا يعني أن الجداول موجودة بالفعل.

## Core tables

### users
- id
- role: student / tenant / owner
- full_name
- gender: male / female
- email (unique)
- phone
- national_id_encrypted
- national_id_hash (اختياري لمنع التكرار دون كشف القيمة)
- password
- governorate_id (nullable؛ يتحقق من إلزاميته حسب الدور)
- email_verified_at
- timestamps

الرقم القومي بيانات حساسة. لا تخزنه Plain Text. إذا احتجنا Unique، لا نستخدم unique index على قيمة Laravel encrypted المتغيرة؛ ندرس HMAC/hash منفصلًا مع مراجعة أمنية.

### Lookups
**governorates:** id, name_ar, name_en, is_active.

**cities:** id, governorate_id, name_ar, name_en, is_active. تبدأ البيانات بأسيوط وأسيوط الجديدة وفق اعتماد بيانات المدن.

**universities:** id, name_ar, name_en, governorate_id nullable, is_active.

**colleges:** id, university_id, name_ar, name_en, is_active.

### student_profiles
- user_id (unique FK)
- college_id
- verification_status
- verified_at
- verified_by_admin_id
- rejection_reason

### user_documents
- id, user_id, document_type
- storage_path (private)
- original_name, mime_type, size
- review_status, reviewed_by_admin_id, reviewed_at, rejection_reason

## Apartment tables

### apartments
- id, owner_id
- city_id, governorate_id
- slug (unique)
- title, description
- monthly_rent (decimal)
- beds_count, rooms_count, capacity
- target_gender, target_audience
- district, address, latitude, longitude
- featured_marker
- utility_notes
- approval_status: pending / approved / rejected
- availability_status: available / rented
- rejection_reason, approved_by_admin_id, approved_at
- views_count (default 0), published_at
- timestamps / soft deletes حسب سياسة الحذف

### apartment_photos
- id, apartment_id
- category: main / bedroom / bathroom / kitchen / elevator / other
- storage_path, sort_order, is_cover
- timestamps

### amenities / apartment_amenity
amenities: id, name_ar, name_en, icon, is_active.
Pivot: apartment_id, amenity_id, unique pair.

### favorites
id, user_id, apartment_id؛ unique pair؛ timestamps.

### apartment_views
id, apartment_id, user_id nullable, visitor_key nullable, viewed_at. آلية منع التكرار تحدد عند التنفيذ.

### apartment_reports
id, apartment_id, reporter_id nullable, created_by_admin_id nullable, reason, description, status, admin_note, resolved_by_admin_id, resolved_at, timestamps.

### apartment_reviews
id, apartment_id, reviewer_id, rating, review_text, moderation_status, timestamps. يمكن فرض unique(reviewer_id, apartment_id) إذا اعتُمدت مراجعة واحدة لكل مستخدم.

## Notifications & CMS
- notifications: Laravel database notifications structure.
- device_tokens: user_id, platform, token (إذا اعتمد Push).
- ads: محتوى تبويب الإعلانات.
- legal_articles أو legal_tips: العنوان والمحتوى والنشر والترتيب.
- admin_audit_logs: تغييرات المراجعة والحالات والبلاغات.

## Advanced tables
- apartment_availability_slots.
- viewing_requests.
- roommate_profiles / roommate_requests.
- apartment_videos أو media table موحدة.
- companies / company_users / company_subscriptions / company_apartments في مرحلة SaaS.
- owner_reviews / listing_reviews عند اعتماد تقييم المالك والإعلان.
- لا تنشئ apartment_comparisons قبل إعادة اعتماد المقارنة.

## العلاقات
- User 1—N Apartments (owner).
- User 1—1 StudentProfile (Student فقط).
- User 1—N UserDocuments.
- City N—1 Governorate.
- College N—1 University.
- Apartment 1—N Photos.
- Apartment N—N Amenities.
- User N—N Apartments عبر Favorites.
- Apartment 1—N Views / Reports / Reviews / ViewingRequests.

## قواعد سلامة البيانات
- Foreign keys وunique constraints.
- unique(email), unique(slug).
- unique(user_id, apartment_id) للمفضلة.
- unique(apartment_id, amenity_id).
- قيود تمنع الإيجار والعدادات السالبة.
- Indexes حسب استعلامات البحث الفعلية.
- استخدم transactions في العمليات المركبة والموافقة.
- لا تخزن قيمة مشتقة مرتين دون سبب أداء وآلية مزامنة.
