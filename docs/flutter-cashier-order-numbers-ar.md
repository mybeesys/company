# My Bee Cashier (Flutter) — أرقام طلبات الكاشير / المطبخ / الطابور

> **الغرض:** ملف واحد لمطوّر Flutter **الكاشير** (والمطبخ إن كان يقرأ نفس الطلبات). مرّره لـ Cursor ونفّذ كل بند.  
> **التاريخ:** 2026-12-27  
> **السيرفر:** سياسة `/settings/cashier-orders` صارت تشغيلية. رقم الفاتورة المحاسبي (`ref_no` / بادئة INV) **لم يتغيّر**.  
> **لا تكسر البيع الحالي:** إذا `cashier_order` = `null` أو `settings.enabled` = `false` ابقَ على السلوك القديم (`ref_no` / `order_no` / `id`).

---

## Cursor — ابدأ من هنا

```text
Read docs/flutter-cashier-order-numbers-ar.md and implement:
1) On shift open / branch or device change: GET /api/cashier-order-settings?establishment_id=&device_id=
2) Keep sending the same stor-sales-invoice and new-order bodies. Do NOT invent the official display number while online.
3) After POST /api/stor-sales-invoice read cashier_order from the response. Keep using message == "Added successfully" as success.
4) After POST /api/new-order keep order_no as the old ORD number. Read cashier_order for the guest/kitchen number.
5) Print / show cashier_order.display on cashier and receipt only when the matching show_* flag is true.
6) Kitchen/KDS: prefer kitchen_number then cashier_order.kitchen. If missing, keep current ticket id/ref.
7) Table sale: create new-order first, then stor-sales-invoice with table_id + table_order_id. The invoice copies the table ticket number. Do not expect a second number.
8) Search: GET /api/cashier-orders/search?q=&establishment_id=&date=YYYY-MM-DD
9) Offline: follow settings.offline_policy exactly. After sync, replace any local number with the server cashier_order.
10) Never send cashier_display_no as a replacement for ref_no. Never change invoice_number / INV handling.
11) Cashier can edit the same company policy: POST or PATCH /api/cashier-order-settings/save. Send only changed fields, or the full settings object. After save, replace local settings with response data.settings.
Follow every checklist item.
```

### Checklist

- [ ] `GET /api/cashier-order-settings?establishment_id={branchId}&device_id={deviceId}` عند فتح الشفت وتبديل الفرع/الجهاز
- [ ] خزّن `data.settings` و`data.terminal` محلياً
- [ ] إذا `data.settings.enabled != true` تجاهل الميزة كلها
- [ ] لا تولّد الرقم الرسمي وأنت Online — السيرفر هو مصدر الرقم
- [ ] أبقِ جسم `POST /api/stor-sales-invoice` كما هو، وأضف فقط إن توفّر: `device_id`, `shift_id`, `order_type`, `dining_type_id`
- [ ] نجاح البيع يبقى: HTTP 200 و`message == "Added successfully"`
- [ ] اقرأ `id`, `ref_no`, `invoice_no`, `cashier_order` من رد البيع — الحقول الجديدة لا تلغي القديمة
- [ ] `POST /api/new-order`: أبقِ `order_no` كما هو (`ORD000123`). الرقم الظاهر من `cashier_order.display`
- [ ] بيع طاولة: `new-order` ثم الفاتورة مع `table_id` + `table_order_id` حتى ينسخ السيرفر نفس الرقم
- [ ] اطبع `cashier_order.display` على الإيصال فقط إذا `show_on_receipt == true`
- [ ] أظهر الرقم على شاشة الكاشير فقط إذا `show_on_cashier == true`
- [ ] حجم الرقم من `display_size`: `normal` | `large` | `xlarge`
- [ ] إذا `warn_reuse == true` نبّه الكاشير أن الرقم أُعيد استخدامه في نفس الفترة
- [ ] المطبخ: `GET /api/kitchen-orders` فيه الآن `display_number`, `kitchen_number`, `system_number`, `cashier_order`
- [ ] إذا `show_on_kds != true` لا تعرض رقم العرض على المطبخ
- [ ] شاشة الطابور: استخدم `display_number` فقط إذا `show_on_queue_screen == true`
- [ ] البحث برقم العرض: `GET /api/cashier-orders/search`
- [ ] إذا الرد 422 و`code == cashier_order_search_date_required` اطلب التاريخ أو الشفت ثم أعد البحث
- [ ] أوفلاين: نفّذ `offline_policy` كما في القسم 6
- [ ] بعد المزامنة استبدل أي رقم محلي بـ `cashier_order` القادم من السيرفر
- [ ] لا ترسل رقم العرض بدل `ref_no` ولا تغيّر مرتجع البيع (`parent_order_id` يبقى `local_id` الفاتورة)
- [ ] استهلاك داخلي / إتلاف: السيرفر لا يصدر رقم طابور — لا تعرض رقم ضيف
- [ ] شاشة إعدادات الكاشير: `GET /api/cashier-order-settings` ثم التعديل عبر `POST /api/cashier-order-settings/save`
- [ ] أرسل الحقول المعدّلة فقط، أو كائن `settings` كاملاً. لا ترسل حقلاً فارغاً إلا إذا قصدت مسحه
- [ ] نجاح الحفظ: HTTP 200 و`ok == true`. بعدها اعتمد `data.settings` من الرد
- [ ] فشل الحفظ: HTTP 422 و`ok == false` واعرض `message`
- [ ] بعد الحفظ أعد تطبيق سياسة الترقيم على الشاشة. لا تغيّر `ref_no` / INV
- [ ] المطبخ يقرأ السياسة فقط. لا تعرض شاشة تعديل إعدادات الترقيم في تطبيق المطبخ

---

## 1) ما الذي تغيّر؟

| الرقم | أين يعيش | هل تغيّر؟ | استخدام Flutter |
|------|----------|-----------|------------------|
| `ref_no` فاتورة البيع | `transactions.ref_no` | لا — ما زال INV من إعدادات البادئة | محاسبة / إرجاع / ZATCA |
| `invoice_no` | ما يرسله الكاشير اليوم | لا | المعرّف المحلي الحالي |
| `order_no` طلب الطاولة | `table_orders.ref_no` مثل `ORD000123` | لا | يبقى في رد `new-order` |
| رقم العرض | `cashier_order.display` | **جديد** | الكاشير، الإيصال، الطابور |
| رقم المطبخ | `cashier_order.kitchen` | **جديد** | KDS |
| المعرّف الداخلي للطلب | `cashier_order.system` | **جديد** | أرشيف/بحث، ليس رقم الفاتورة |

الإعداد من الداشبورد: `http://{tenant}/settings/cashier-orders`  
والكاشير يعدّل نفس السياسة عبر `POST /api/cashier-order-settings/save`. الحفظ من أي جهة يظهر للطرف الآخر.

---

## 2) جلب السياسة

```http
GET /api/cashier-order-settings?establishment_id=3&device_id=12
```

`device_id` = `est_pos.id` الخاص بجهاز الكاشير الحالي.

```json
{
  "ok": true,
  "data": {
    "operational": true,
    "editable": true,
    "timezone": "Asia/Riyadh",
    "invoice_ref_unchanged": true,
    "establishment_id": 3,
    "settings": {
      "enabled": true,
      "scope": "company",
      "reset_policy": "daily",
      "shift_source": "register_shift",
      "start_number": 1,
      "padding": 3,
      "cycle_enabled": false,
      "cycle_max": 99,
      "allocation": "central",
      "format_pattern": "{prefix}{separator}{padded}",
      "separator": "-",
      "show_on_cashier": true,
      "show_on_receipt": true,
      "show_on_kds": true,
      "show_on_queue_screen": true,
      "kitchen_same_as_display": true,
      "display_size": "xlarge",
      "search_by_display": true,
      "search_requires_date_when_cycled": true,
      "offline_policy": "terminal_prefix",
      "apply_dining_prefixes": false,
      "dining_type_prefixes": {},
      "service_type_prefixes": {},
      "terminals": {}
    },
    "terminal": {
      "device_id": 12,
      "name": "كاشير 1",
      "ref": "POS1",
      "establishment_id": 3,
      "enabled": true,
      "prefix": "A",
      "range_from": 1,
      "range_to": 500
    },
    "service_types": [
      { "id": 1, "name_ar": "محلي", "name_en": "Dine In", "prefix": "" }
    ],
    "dining_types": [
      { "id": 2, "name_ar": "سفري", "name_en": "Takeout", "prefix": "" }
    ],
    "terminals_catalog": [
      {
        "device_id": 12,
        "name": "كاشير 1",
        "ref": "POS1",
        "establishment_id": 3,
        "branch_name": "الفرع الرئيسي",
        "branch_name_en": "Main",
        "enabled": true,
        "prefix": "A",
        "range_from": 1,
        "range_to": 500
      }
    ],
    "options": {
      "reset_policy": ["daily", "shift", "never"],
      "allocation": ["central", "prefix", "range"],
      "offline_policy": ["refuse", "terminal_prefix", "local_temp"]
    }
  }
}
```

أعد الجلب إذا غيّر المدير الإعدادات ثم عاد الكاشير للواجهة. لا تعتمد على كاش قديم بعد تبديل الفرع.

الحقول الجديدة `editable` و`terminals_catalog` و`options` إضافية. العملاء القدامى يتجاهلونها.

---

## 2-ب) تعديل السياسة من الكاشير

نفس إعدادات `/settings/cashier-orders`. الحفظ من الكاشير يعدّل سياسة الشركة كلها، وليس جهازاً واحداً فقط.

```http
POST /api/cashier-order-settings/save
PATCH /api/cashier-order-settings/save
Content-Type: application/json
Accept: application/json
Accept-Language: ar
```

أرسل الحقول المعدّلة فقط:

```json
{
  "establishment_id": 3,
  "device_id": 12,
  "settings": {
    "padding": 3,
    "reset_policy": "daily",
    "show_on_receipt": true
  }
}
```

أو أرسل كائن الإعدادات كاملاً كما رجع من GET. الحقول غير المرسلة تبقى كما هي على السيرفر.

لتعديل بادئة جهاز واحد دون مسح باقي الأجهزة:

```json
{
  "settings": {
    "allocation": "prefix",
    "terminals": {
      "12": { "enabled": true, "prefix": "A", "range_from": 1, "range_to": 500 }
    }
  }
}
```

يمكن أيضاً إرسال `terminals_catalog` كما رجع من GET. السيرفر يحوّله حسب `device_id`.

نجاح الحفظ:

```json
{
  "ok": true,
  "message": "تم تعديل إعدادات طلبات الكاشير بنجاح",
  "data": { }
}
```

`data` هنا نفس شكل GET. اعتمد `data.settings` و`data.terminal` بعد الحفظ.

فشل التحقق: HTTP 422

```json
{
  "ok": false,
  "code": "settings_invalid",
  "message": "...",
  "errors": { }
}
```

قواعد مهمة:

- السياسة على مستوى الشركة. تعديلها من كاشير فرع يظهر لباقي الأجهزة بعد إعادة الجلب
- لا تصفّر عدّاد الأرقام عند الحفظ. الأرقام الصادرة سابقاً تبقى كما هي. التغيير يسري على الطلبات التالية
- `ref_no` وبادئة INV لا يتغيران
- لا تحفظ وأنت أوفلاين. إن فشل الطلب أبقِ آخر سياسة ناجحة
- بعد الحفظ أعد `GET /api/cashier-order-settings` إذا أردت مزامنة جهاز آخر
- قيم القوائم المنسدلة من `data.options`
- مدى الأرقام: `padding` من 1 إلى 8، و`start_number` / `cycle_max` أعداد صحيحة
- `separator` حرف واحد: `-` أو `/` أو `.` أو مسافة أو فارغ

---

## 3) الحقول التي يجب أن يستمر الكاشير بإرسالها

السيرفر يرقّم من هذه القيم. النقص لا يفشل البيع، لكنه قد يضعف البادئة أو الشفت.

### بيع سفري / بدون طاولة — `POST /api/stor-sales-invoice`

أبقِ كل الحقول الحالية، وتأكد من:

| حقل | مطلوب للترقيم | ملاحظة |
|-----|----------------|--------|
| `establishment_id` | نعم | الفرع |
| `device_id` | نعم إن وُجد جهاز مربوط | رقم `est_pos.id` |
| `shift_id` | نعم إذا `reset_policy = shift` | نفس رقم شفت الصندوق |
| `order_type` | نعم إذا بادئة نوع الخدمة مفعّلة | رقم `GET /api/types-of-service` |
| `dining_type_id` | اختياري | رقم نوع الضيافة إن وُجد عندكم |
| `user_id` | كما اليوم | |
| `table_id` / `table_order_id` | لبيع الطاولة فقط | انظر القسم 4 |

### رد البيع الجديد (الحقول القديمة باقية)

```json
{
  "message": "Added successfully",
  "id": 8801,
  "ref_no": "INV00-2026/0123",
  "invoice_no": "LOCAL-55",
  "cashier_order": {
    "enabled": true,
    "seq": 45,
    "display": "A-045",
    "system": "20261227-045",
    "kitchen": "A-045",
    "period": "daily:20261227",
    "reused": false,
    "show_on_cashier": true,
    "show_on_receipt": true,
    "show_on_kds": true,
    "show_on_queue_screen": true,
    "display_size": "xlarge",
    "warn_reuse": false
  }
}
```

إذا السياسة مطفأة أو الترقيم غير جاهز: `"cashier_order": null` والبيع ناجح كالسابق.

اطبع على الإيصال:

1. رقم الفاتورة `ref_no` كما اليوم (محاسبي)
2. رقم العرض `cashier_order.display` بحجم `display_size` إذا `show_on_receipt`

لا تستبدل أحدهما بالآخر.

---

## 4) طلب الطاولة

```http
POST /api/new-order
```

أضف إن توفّر: `device_id`, `shift_id`, `dining_type_id`. `order_type` يبقى رقم نوع الخدمة كما في ملف منع التكرار.

الرد:

```json
{
  "status": true,
  "message": "Order saved",
  "order_id": 501,
  "order_no": "ORD000501",
  "cashier_order": {
    "display": "A-045",
    "kitchen": "A-045",
    "system": "20261227-045"
  }
}
```

- `order_no` لم يتغيّر. أي شاشة قديمة تعتمد عليه تبقى تعمل.
- الرقم الظاهر للضيف/المطبخ = `cashier_order.display` / `cashier_order.kitchen`
- عند إغلاق الطاولة: `POST /api/stor-sales-invoice` مع `table_id` + `table_order_id` كما في `docs/flutter-cashier-table-order-no-duplicate-ar.md`
- فاتورة الطاولة **تنسخ** رقم طلب الطاولة. لا تتوقع رقماً جديداً ولا تطبع رقمين مختلفين لنفس الطلب

تعديل طلب طاولة قائم (إضافة أصناف) **لا** يصدر رقماً جديداً.

إلغاء الطلب: `POST /api/cancel-order`. إذا `void_recycles_number = true` قد يعود الرقم للطلب التالي. لا تعد استخدامه محلياً من عندك.

---

## 5) المطبخ والطابور وقائمة طلبات الفرع

`GET /api/kitchen-orders` و`GET /api/establishment-orders/{id}` و`GET /api/orders` تضيف بدون حذف أي مفتاح قديم:

```json
{
  "id": 501,
  "source": "local",
  "display_number": "A-045",
  "kitchen_number": "A-045",
  "system_number": "20261227-045",
  "cashier_order": { "display": "A-045", "kitchen": "A-045" }
}
```

قواعد العرض:

| الشاشة | الشرط | الرقم |
|--------|--------|------|
| كاشير | `show_on_cashier` | `display` |
| إيصال | `show_on_receipt` | `display` |
| مطبخ | `show_on_kds` | `kitchen_number` ثم `cashier_order.kitchen` |
| طابور | `show_on_queue_screen` | `display_number` |

إذا الحقول الجديدة `null` ارجع للعرض القديم (`id` / `ref_no` / `order_no`).

البث اللحظي للمطبخ يستخدم نفس `formatOrder`، لذلك الحقول الجديدة تصل مع `kitchen:order:created` و`kitchen:order:updated`.

---

## 6) الأوفلاين

المصدر: `settings.offline_policy`

| القيمة | سلوك Flutter |
|--------|----------------|
| `refuse` | امنع إنشاء طلب جديد حتى عودة الشبكة |
| `terminal_prefix` | أصدر رقماً محلياً ببادئة الجهاز (`terminal.prefix`) وعداد محلي لنفس الفترة، ثم بعد المزامنة اعتمد رقم السيرفر |
| `local_temp` | أظهر رقماً مؤقتاً مثل `TMP-12` ثم استبدله بعد المزامنة |

قواعد إلزامية:

- العداد المحلي منفصل لكل جهاز ولكل فترة (`daily:YYYYMMDD` أو الشفت)
- بعد نجاح `stor-sales-invoice` أو `new-order` الرقم الرسمي هو رد السيرفر حتى لو اختلف عن المحلي
- لا ترسل الرقم المحلي كأنه `ref_no`
- إذا طبعت قبل المزامنة، أعد الطباعة أو أظهر الرقم الرسمي بعد الرد

السيرفر لا يعتمد الرقم المحلي كرقم رسمي. هذا مقصود حتى لا يتصادم جهازان.

---

## 7) البحث

```http
GET /api/cashier-orders/search?q=A-045&establishment_id=3&date=2026-12-27
GET /api/cashier-orders/search?q=A-045&establishment_id=3&shift_id=15
```

- `q` إلزامي
- يبحث في رقم العرض + رقم المطبخ + `ref_no` + `invoice_no` + الرقم الداخلي
- إذا `cycle_enabled` و`search_requires_date_when_cycled` بدون `date` وبدون `shift_id` → HTTP 422 و`code = cashier_order_search_date_required`

```json
{
  "data": [
    {
      "source": "pos",
      "id": 8801,
      "ref_no": "INV00-2026/0123",
      "invoice_no": "LOCAL-55",
      "local_id": "LOCAL-55",
      "cashier_order": { "display": "A-045" }
    }
  ]
}
```

مرتجع البيع لا يتغيّر: `POST /api/stor-sell-return` ما زال يعتمد `parent_order_id` = `local_id` الفاتورة الأصلية.

---

## 8) شكل الرقم — للعرض المحلي أوفلاين فقط

الرموز: `{prefix}` `{dining}` `{padded}` `{seq}` `{date}` `{shift}` `{separator}`

مثال سياسة متعددة الأجهزة:

- `format_pattern = {prefix}{separator}{padded}`
- `padding = 3`
- جهاز بادئته `A`
- التسلسل 45
- النتيجة `A-045`

`date` = `YYYYMMDD` بتوقيت `Asia/Riyadh`.  
`shift` يظهر فقط إذا `reset_policy = shift`.

لا تستخدم هذه القواعد لتجاوز رقم السيرفر وأنت Online.

---

## 9) أخطاء يجب تجنبها

| خطأ | النتيجة |
|-----|---------|
| اعتبار `cashier_order.display` رقم فاتورة ZATCA | فشل الربط الضريبي / الأرشيف |
| توليد رقم Online محلياً ثم تجاهل رد السيرفر | رقم مطبخ مختلف عن السيرفر |
| بيع طاولة بدون `table_order_id` | رقم طاولة ورقم فاتورة مختلفان + خطر تكرار المطبخ |
| إخفاء الطلب إذا `cashier_order` null | كسر الفروع التي لم تفعّل السياسة أو الطلبات القديمة |
| البحث برقم 45 بعد التدوير بدون تاريخ | نتائج متعددة — السيرفر يرفض إن كان الإعداد مفعّلاً |
| تغيير `order_no` في الواجهة القديمة | كسر شاشات تعتمد `ORD...` |

---

## 10) اختبار قبول سريع

1. أطفئ السياسة من `/settings/cashier-orders` → البيع والطباعة كما قبل هذا الملف، و`cashier_order` يكون `null`
2. فعّل السياسة وقالب تجزئة → بيع سفري Online → الرد فيه `cashier_order.display` مثل `001`
3. اطبع الإيصال: يظهر INV كما هو + رقم العرض
4. افتح طاولة → `new-order` يرجع `ORD...` و`cashier_order.display` → ادفع بنفس `table_order_id` → فاتورة البيع تحمل نفس `display`
5. المطبخ يعرض `kitchen_number` لنفس الطلب مرة واحدة
6. جهازان ببادئة مختلفة وقالب `multi_pos` → `A-001` و`B-001` بلا تصادم
7. دور الرقم حتى 99 ثم ابحث عن `01` بدون تاريخ → 422 ثم أعد البحث مع تاريخ اليوم
