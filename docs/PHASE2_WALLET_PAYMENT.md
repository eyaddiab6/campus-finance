# Phase 2: Wallet and Meal Plan payment

اتنفذت Phase 2 بس على branch `integration/m2-final` بتاريخ 2026-12-12. مفيش شغل اتعمل في Phase 3 أو Payroll/Budget، ومفيش migration اتشغلت على application database.

## اللي اتصلّح

- الاشتراك الجديد بيتدفع من الـWallet. Laravel بيعمل lock للطالب، يراجع UUID `Idempotency-Key`، يعمل lock للخطة ويقرأ السعر الحقيقي، ثم يستخدم `debitForMealPlan` الموجودة عشان يعمل lock للمحفظة وخصم بالـinteger cents.
- الخصم و`purchase` ledger entry بالـreference `meal_subscription` والاشتراك وrequest key ونسخة السعر المدفوع كلهم جوه transaction واحدة. أي failure بيرجّعهم كلهم، بما فيهم failure بعد تنفيذ الخصم نفسه.
- نفس الطالب ونفس المفتاح ونفس الخطة بيرجعوا نفس الاشتراك والإيصال من غير خصم تاني. نفس المفتاح لخطة تانية بيترفض. فيه unique constraint لكل طالب، والـstudent lock بينسّق الدفع مع checkout وtop-up.
- اتصلّح كمان replay لما plan ID يتبعت بحروف مختلفة على database بتستخدم case-insensitive collation.
- مفيش unpaid invoice بيتعمل للاشتراك المدفوع. `invoiceId` بيرجع `null`. التاريخ القديم وtuition invoices فضلوا زي ما هم، و`InvoiceService` ما اتغيرش.
- تاريخ النهاية شامل اليوم الأخير. الاشتراك القديم اللي انتهى بيتعرض `expired`، والتجديد مسموح بمفتاح جديد مع الاحتفاظ بالتاريخ. الإلغاء مش بيعمل automatic refund؛ الإيصال والـledger بيفضلوا موجودين.
- Wallet summary بيحسب الفرق بين purchases/refunds بالـinteger cents عشان يتجنب نتيجة زي `0.30 - 0.20 = 0.099999...`. تحويل JSON numbers بيحصل بعد الحساب.
- Angular بيبعت UUID، يحتفظ بيه لإعادة محاولة نفس الخطة بعد error في نفس app session، يمنع الضغط المتكرر أثناء الدفع، يعرض insufficient balance وpayment receipt، ويحدّث balance وtransactions وsubscriptions. لو refresh فشل بعد نجاح الدفع، الإيصال المؤكد بيفضل ظاهر مع رسالة واضحة. SCSS الحالية ما اتغيرتش.

## الملفات المتعدّلة في Phase 2

Backend:

- `backend/app/Services/MealPlanService.php`
- `backend/app/Services/WalletService.php`
- `backend/app/Models/MealSubscription.php`
- `backend/app/Models/WalletTransaction.php`
- `backend/app/Http/Controllers/Api/MealPlanController.php`
- `backend/app/Http/Resources/MealSubscriptionResource.php`
- `backend/tests/Feature/YassinFeaturesTest.php`
- `backend/database/migrations/2026_12_12_000001_add_wallet_payment_to_meal_subscriptions_table.php` (new)
- `backend/tests/Feature/MealPlanWalletPaymentTest.php` (new)
- `backend/tests/Feature/MealPlanConcurrencyTest.php` (new)
- `backend/tests/Support/meal-payment-worker.php` (new)

Angular:

- `src/app/core/models/campus.models.ts`
- `src/app/core/services/meal-plan.service.ts`
- `src/app/core/services/meal-plan.service.spec.ts`
- `src/app/features/meal-plans/meal-plans.ts`
- `src/app/features/meal-plans/meal-plans.html`
- `src/app/features/meal-plans/meal-plans.spec.ts`

Documentation:

- `docs/MILESTONE2_API_CONTRACT.md`
- `docs/ARCHITECTURE.md`
- `docs/TESTING.md`
- `README.md`
- `docs/FEATURES_AND_ROLES.md`
- `docs/DEMO_SCRIPT.md`
- `docs/EVALUATION_QA.md`
- `docs/PHASE2_WALLET_PAYMENT.md` (this file, new)

الـ25 ملف دول هم تغييرات الـsource/tests/docs. أدوات التشغيل والنسخ الاحتياطية المحلية موجودة تحت `tmp/` المتجاهلة من Git؛ مفيش dependencies أو lockfiles اتغيّرت.

## الاختبارات اللي اتشغّلت فعلًا

من `backend/` باستخدام PHP 8.4.28 المحلي، مع تثبيت dependencies من الـlockfiles الموجودة:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
Remove-Item Env:PHASE2_MYSQL_TEST_CONFIG -ErrorAction SilentlyContinue
& '../tmp/phase1-tools/php84-runtime/php.exe' artisan test --compact
```

النتيجة: **76 passed, 289 assertions, 5 skipped, exit 0**. الـ5 skips هم اختبارات التزامن الاختيارية، واتشغّلوا بشكل منفصل تحت.

الـfeature suite الجديدة فيها 21 case للتسعير الحقيقي، insufficient funds، منع الدوبليكيت، key conflicts، rollback بعد debit حقيقي، إلغاء وتجديد وexpiry، authorization، legacy invoice/ledger compatibility، DB uniqueness، وmigration down/up مع الحفاظ على صف قديم. اختبار Yassin القديم اتحدّث عشان يتوقع wallet payment بدل unpaid invoice؛ مفيش tests اتشالت.

تشغيل اختبارات التزامن من `backend/`، بعد إعداد instance جديدة معزولة وprivate config:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:PHASE2_MYSQL_TEST_CONFIG=(Resolve-Path '../tmp/phase2-tools/isolated-database.json').Path
& '../tmp/phase1-tools/php84-runtime/php.exe' vendor/bin/phpunit tests/Feature/MealPlanConcurrencyTest.php --no-progress
```

النتيجة: **5 passed, 90 assertions, exit 0** على **MariaDB 10.11.19 / InnoDB** عبر `pdo_mysql`. **Oracle MySQL 8 ما اتختبرش** لأنه ماكانش متاح. الـtests استخدمت PHP processes مستقلة واتأكدت إنها مستنية نفس student row lock قبل إطلاق الطلبات. السيناريوهات: نفس المفتاح بالتوازي، مفاتيح مختلفة لنفس الطالب، cafeteria checkout مع meal payment برصيد لا يكفي الاتنين، نفس الحالة برصيد يكفي الاتنين، وcanonical plan identity replay.

الـinstance كانت على `127.0.0.1:33179` ببيانات جديدة تحت `tmp/phase2-mariadb-*`. الـsuite بترفض port 3306 وبتتحقق من `@@datadir` قبل إنشاء أي database. كل test بيعمل database عشوائية خاصة بيه وبيحذفها بعده. اتأكدنا إن عدد databases الاختبار المتبقية صفر، وبعدين عملنا graceful shutdown للـinstance وتحققنا إن الـprocess اتقفل والـport مبقاش عليه listener. مفيش application `.env` اتغيرت ولا Windows service اتعدلت.

من repository root:

```powershell
$env:CHROME_BIN='C:/Program Files/Google/Chrome/Application/chrome.exe'
npm.cmd test -- --watch=false --browsers=ChromeHeadless
npm.cmd run build
```

النتيجة: **115 Angular tests SUCCESS**، والـproduction build **exit 0**. اتضاف 13 Angular test على إجمالي Phase 1 البالغ 102؛ الاختبارات الموجودة اتحدثت بدون حذفها. فيه نفس 3 build warnings القديمة: `payroll.scss` 4.78 kB و`food-ordering.scss` 4.65 kB فوق warning budget 4 kB، و`logrocket` CommonJS.

قبل الإصلاحات حصلت failures فعلية بتثبت المشاكل: backend payment tests فشل منها 14 من 16 وقتها، وAngular targeted tests فشل منها 8 من 13 وقتها. اختبار case-insensitive plan replay فشل على MariaDB قبل إصلاحه، وبعدها suite التزامن كاملة نجحت. الأرقام دي تاريخ دورة الإصلاح، مش failures متبقية.

## حفظ الشغل والـGit

قبل التعديل اتعملت نسخة كاملة لـ160 ملف موجودين وقت بداية Phase 2، ومعاها staged/unstaged patches وhashes، تحت `tmp/phase2-safety-2026-12-12T16-46-05-924Z/`.

فحص الحفظ المحلي:

```powershell
node tmp/phase2-tools/verify-preservation.cjs
```

الفحص بيقارن HEAD والـindex والـstaged diff بالـsnapshot، ويراجع hashes كل النسخ الأصلية وكل ملف خارج نطاق Phase 2. الـ152 staged files فضلوا بنفس المحتوى. كل الـ8 ملفات اللي كانت untracked وقت بداية Phase 2، بما فيهم تقارير Milestone 1 الثلاثة وشغل Phase 1 الجديد، فضلوا untracked وبنفس الـbytes. تعديلات Phase 1 غير المرتبطة بالمرحلة دي ما اتغيرتش؛ تحديثات التوثيق المشتركة اتضافت فوق الموجود.

`WalletService.php` احتفظت بالـimplementation المحلي الموجود. التغيير المقصود فيها محدود لـ5 أسطر: 3 أسطر summary arithmetic، وسطرين لتوحيد `meal_subscription` مع قراءة legacy reference. باقي الملف متحقق إنه مطابق للنسخة الأصلية. مفيش stage/unstage/commit/push/merge/reset/stash/clean اتعمل.

## اللي لسه محتاج متابعة

- لازم تطبيق الـmigration الجديدة على الـdatabase المقصودة ضمن إجراءات الفريق قبل استخدام feature دي؛ ده ما اتعملش على application database في المهمة دي.
- مطلوب اختبار Oracle MySQL المستهدف قبل الاعتماد على مطابقته لـMariaDB. اختبارات التزامن opt-in ومش مفعلة تلقائيًا في CI الحالية.
- مفيش live browser-to-Laravel end-to-end run أو live GitHub Actions run اتعمل؛ التحقق هنا automated Angular وLaravel واختبارات database مستقلة.
- UUID retry في Angular محفوظ في الذاكرة طول app session؛ full reload بيبدأ client request جديدة. Backend active-subscription protection بتفضل موجودة.
- مفيش real payment gateway ولا automatic meal-plan refund policy جديدة. Top-ups فضلوا demo credits. مفيش Phase 3 بدأت.
