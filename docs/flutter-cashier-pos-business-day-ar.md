# My Bee Cashier (Flutter) — يوم العمل وفتح/إغلاق اليوم

> **الغرض:** ملف واحد لمطوّر Flutter **الكاشير**. مرّره لـ Cursor ونفّذ كل بند.  
> **التاريخ:** 2026-12-27  
> **السيرفر:** إعدادات نقاط البيع صارت متاحة للكاشير. الافتراضي: يوم العمل من **04:00** حتى **04:00** صباح اليوم التالي، بتوقيت `Asia/Riyadh`.  
> **لا تكسر الشفت الحالي:** `POST /api/shift-open` و`POST /api/shift-close` يبقيان كما هما. فتح اليوم وإغلاقه طبقة منفصلة فوق الشفت.

---

## Cursor — ابدأ من هنا

```text
Read docs/flutter-cashier-pos-business-day-ar.md and implement:
1) On branch select / shift screen open: GET /api/pos-settings?establishment_id={branchId}
2) Show day_start_time, day_end_time, business_date, window_start, window_end, and day_open
3) Open the business day with POST /api/pos-day/open using establishment_id and user_id (creator_id also accepted)
4) Close the business day with POST /api/pos-day/close using establishment_id and user_id
5) Keep POST /api/shift-open and POST /api/shift-close exactly as today. Do not replace shift open/close with day open/close
6) Closing the day does NOT close an open cashier shift. If open_shifts > 0, warn the cashier and keep the shift flow
7) If GET fails or day APIs are unavailable, keep the current cashier shift behavior
8) Do not invent the business date locally while online. Use data.business_date from the server
Follow every checklist item.
```

### Checklist

- [ ] `GET /api/pos-settings?establishment_id={branchId}` عند اختيار الفرع وفتح شاشة الشفت
- [ ] اعرض `day_start_time` و`day_end_time` و`timezone`
- [ ] اعرض `business_date` ونافذة `window_start` → `window_end`
- [ ] إذا `day_open == true` أظهر أن اليوم مفتوح، وزر إغلاق اليوم
- [ ] إذا `day_open == false` أظهر زر فتح اليوم
- [ ] فتح اليوم: `POST /api/pos-day/open` مع `establishment_id` و`user_id`
- [ ] إغلاق اليوم: `POST /api/pos-day/close` مع `establishment_id` و`user_id`
- [ ] `user_id` هو رقم الموظف. يُقبل أيضاً `creator_id` بنفس قيمة فتح الشفت
- [ ] لا ترسل `business_date` إلا إذا اختار المستخدم يوماً محدداً. الافتراضي يحسبه السيرفر
- [ ] نجاح العملية: HTTP 200 و`ok == true`
- [ ] الفشل: HTTP 422 و`ok == false` واعرض `message`، واستخدم `code` للتفريع
- [ ] بعد الفتح أو الإغلاق أعد قراءة `data` من نفس الرد، أو أعد `GET /api/pos-settings`
- [ ] أبقِ `POST /api/shift-open` و`POST /api/shift-close` كما هما
- [ ] إغلاق اليوم لا يغلق الشفت. إذا `open_shifts > 0` نبّه الكاشير أن الشفت ما زال مفتوحاً
- [ ] لا تمنع البيع فقط لأن اليوم غير مفتوح يدوياً. نافذة 04:00 تعمل حتى بدون فتح يدوي
- [ ] الملخص من `data.summary`: `hours`, `shift_count`, `open_shifts`, `closed_shifts`
- [ ] إذا فشل الجلب، لا توقف الكاشير. أبقِ سلوك الشفت الحالي

---

## 1) الفرق بين اليوم والشفت

| العملية | من ينفّذها | ماذا تغيّر |
|---------|------------|------------|
| فتح الشفت | الكاشير كما اليوم | `POST /api/shift-open` |
| إغلاق الشفت | الكاشير كما اليوم | `POST /api/shift-close` |
| فتح يوم العمل | جديد | `POST /api/pos-day/open` |
| إغلاق يوم العمل | جديد | `POST /api/pos-day/close` |

خلال يوم عمل واحد يمكن فتح وإغلاق أكثر من شفت.  
اليوم الافتراضي يبدأ 04:00 وينتهي 04:00 صباح اليوم التالي. مثال: الساعة 02:30 يوم 28 ما زالت ضمن يوم عمل 27.

---

## 2) جلب الإعدادات وحالة اليوم

```http
GET /api/pos-settings?establishment_id=3
```

`establishment_id` إلزامي.

```json
{
  "ok": true,
  "data": {
    "timezone": "Asia/Riyadh",
    "day_start_time": "04:00",
    "day_end_time": "04:00",
    "configured": false,
    "establishment_id": 3,
    "business_date": "2026-12-27",
    "window_start": "2026-12-27 04:00:00",
    "window_end": "2026-12-28 04:00:00",
    "day_open": false,
    "day": null,
    "summary": {
      "hours": "6:10",
      "shift_count": 2,
      "open_shifts": 1,
      "closed_shifts": 1
    },
    "cashier_shift_unchanged": true
  }
}
```

إذا فُتح اليوم يدوياً:

```json
{
  "day_open": true,
  "day": {
    "id": 12,
    "business_date": "2026-12-27",
    "status": "open",
    "opened_at": "2026-12-27 08:05:00",
    "closed_at": null
  }
}
```

- `configured == false` يعني لم تُحفظ إعدادات من الداشبورد، والسيرفر يستخدم 04:00 → 04:00
- إذا غيّر المدير البداية/النهاية من `/settings/pos`، الكاشير يعرض القيم القادمة من هذا الـ GET ولا يثبّت 04:00 في الكود
- `summary.hours` بصيغة `ساعات:دقائق`

بدون `establishment_id`:

```json
{
  "ok": false,
  "code": "establishment_id_required",
  "message": "establishment_id مطلوب."
}
```

HTTP 422.

---

## 3) فتح اليوم

```http
POST /api/pos-day/open
Content-Type: application/json
```

```json
{
  "establishment_id": 3,
  "user_id": 18,
  "notes": null
}
```

`creator_id` مقبول بدل `user_id`.  
`business_date` اختياري بصيغة `YYYY-MM-DD`. إذا حُذف يحسب السيرفر يوم العمل الحالي حسب النافذة.

نجاح HTTP 200:

```json
{
  "ok": true,
  "code": "day_opened",
  "message": "تم فتح يوم العمل.",
  "data": {
    "day_open": true,
    "business_date": "2026-12-27"
  }
}
```

فشل HTTP 422:

| code | المعنى | ماذا يفعل الكاشير |
|------|--------|-------------------|
| `day_already_open` | يوجد يوم مفتوح لهذا الفرع | اعرض الرسالة ولا تفتح يوماً ثانياً |
| `day_already_recorded` | هذا اليوم مسجّل مسبقاً | اعرض الرسالة |
| `days_table_missing` | الجداول غير جاهزة على السيرفر | أبقِ الشفت الحالي وأظهر الرسالة |

بعد النجاح حدّث الشاشة من `data`.

---

## 4) إغلاق اليوم

```http
POST /api/pos-day/close
Content-Type: application/json
```

```json
{
  "establishment_id": 3,
  "user_id": 18
}
```

نجاح HTTP 200:

```json
{
  "ok": true,
  "code": "day_closed",
  "message": "تم إغلاق يوم العمل.",
  "open_shifts": 0,
  "data": {
    "day_open": false
  }
}
```

إذا بقي شفت مفتوح:

```json
{
  "ok": true,
  "code": "day_closed_with_open_shifts",
  "message": "تم إغلاق يوم العمل. ما زال هناك 1 شفت مفتوح على الكاشير ولم يُغلق تلقائياً.",
  "open_shifts": 1
}
```

اليوم أُغلق، والشفت **لم** يُغلق. الكاشير يغلق الشفت لاحقاً عبر `POST /api/shift-close` كما اليوم.

إذا لا يوجد يوم مفتوح: HTTP 422 و`code = no_open_day`.

---

## 5) الشفت الحالي لا يتغيّر

أبقِ كما هو:

```http
POST /api/shift-open
POST /api/shift-close
```

لا تحذف حقول الشفت الحالية (`establishment_id`, `creator_id`, `shift_number`, `created_at`, `initial_amount`, `close_amount`, `closed_at`).

السيرفر يربط الشفت بيوم العمل داخلياً عند الفتح. الكاشير لا يحتاج إرسال `business_date` مع فتح الشفت.

---

## 6) ترتيب مقترح على شاشة الكاشير

1. اختيار الفرع
2. `GET /api/pos-settings?establishment_id=`
3. عرض يوم العمل والنافذة وعدد الشفتات
4. إن لم يكن اليوم مفتوحاً يدوياً: زر **فتح اليوم**
5. فتح الشفت كالمعتاد
6. البيع كالمعتاد
7. إغلاق الشفت كالمعتاد
8. عند نهاية يوم العمل: زر **إغلاق اليوم**
9. إذا بقي شفت مفتوح بعد إغلاق اليوم، اطلب إغلاق الشفت ولا تغلقه بصمت

يمكن فتح الشفت حتى لو لم يُفتح اليوم يدوياً. الفتح اليدوي اختياري للتسجيل والساعات، ونافذة 04:00 تعمل بدونه.

---

## 7) أخطاء يجب تجنبها

| خطأ | النتيجة |
|-----|---------|
| استبدال `shift-open` بـ `pos-day/open` | ينكسر الصندوق والشفت الحالي |
| إغلاق الشفت تلقائياً عند إغلاق اليوم | يضيع إغلاق الصندوق الذي يعمله الكاشير اليوم |
| حساب يوم العمل محلياً بساعة الجهاز | يختلف عن `Asia/Riyadh` وعن إعدادات الفرع |
| تثبيت 04:00 داخل التطبيق وتجاهل GET | لا تظهر تعديلات الداشبورد |
| منع البيع إذا `day_open == false` | يوقف محلات لم تفتح اليوم يدوياً |
| اعتبار فشل GET سبباً لإيقاف الكاشير | الشفت الحالي يجب أن يبقى يعمل |

---

## 8) اختبار قبول سريع

1. `GET /api/pos-settings?establishment_id=` يرجع `04:00` و`04:00` إذا لم تُحفظ إعدادات
2. الساعة 03:30 بتوقيت الرياض ترجع `business_date` لليوم السابق
3. الساعة 04:00 ترجع تاريخ اليوم الحالي
4. `POST /api/pos-day/open` ثم GET → `day_open = true`
5. فتح شفت بعد فتح اليوم ما زال يعمل عبر `shift-open`
6. `POST /api/pos-day/close` والشفت مفتوح → اليوم يُغلق و`open_shifts >= 1` والشفت يبقى مفتوحاً
7. `shift-close` ما زال يغلق الشفت كما قبل هذا الملف
8. تغيير البداية/النهاية من `/settings/pos` ثم GET يعرض القيم الجديدة
