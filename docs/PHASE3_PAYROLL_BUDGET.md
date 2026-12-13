# Phase 3: Ali's Payroll and Department Budget

اتنفذت Phase 3 بس بتاريخ 2026-12-12 على `integration/m2-final`. مفيش Phase 4 بدأت، ومفيش commit/push/merge أو تغيير في الـstaging area اتعمل.

## نقطة البداية وحفظ الشغل

الـremote-tracking ref الموجودة `origin/feature/ali-payroll-budget` عند `3ba5eaa` كانت بالفعل ancestor من `master`. ملفات Payroll/Budget كانت مطابقة لشغل Ali في الفرع ده، لكنها بتستخدم MockData/localStorage ومفيش backend للموظفين والميزانية. المقارنة تمت محليًا من غير merge أو تغيير refs.

قبل التعديل اتعمل snapshot لـ229 ملف، مع hashes وstaged/unstaged patches، تحت `tmp/phase3-safety-2026-12-12T17-37-21-697Z/`. ملفات Phase 1/2 خارج إضافات التوثيق المشتركة محفوظة، بما فيها Wallet/Meal Plan/Money والاختبارات وSCSS والـlockfiles. تقارير Milestone 1 الثلاثة محفوظة بنفس الـbytes ولسه untracked. تعديل الـroutes والـDatabaseSeeder مجرد إضافات للمرحلة دي فوق الكود الموجود.

فحص `node tmp/phase3-tools/verify-preservation.cjs` نجح: HEAD والـbranch والـindex والـstaged diff مطابقين للـsnapshot، الـ152 staged files زي ما كانوا، وكل229 نسخة أصلية اتراجعت. الـ214 ملف خارج تعديلات Phase 3 مطابقين byte-for-byte، وكل13 ملف كانوا untracked لسه بنفس المحتوى والحالة. تغييرات المرحلة دي45 source/test/doc files:15 تعديل و30 ملف جديد، وكلها unstaged.

## اللي اتنفذ

- Employee CRUD من Laravel: code/name/department/base salary/active state. الحذف archive، فالتاريخ مش بيضيع. الموظف HR record مستقل عن login users؛ مفيش authentication system جديدة.
- Payroll شهرية بالحساب `base salary + total shift allowance - deductions` باستخدام integer cents. الاسم والكود والقسم والمرتب بيتحفظوا snapshot، فتعديل الموظف بعد كده مش بيغيّر تاريخ المرتبات.
- UUID request key محفوظ لكل accounting/admin actor، مع unique employee/month constraint وrow locks. تكرار نفس الطلب بيرجع السجل الأصلي، وتغيير تفاصيل بنفس المفتاح أو إنشاء مرتب تاني لنفس الشهر بيترفض.
- تأكيد الدفع بيسجل paid status وpayer/time مرة واحدة، وبيتحقق من أموال القسم. الفشل بيسيب المرتب pending. ده تأكيد محاسبي داخلي، مش تحويل بنكي.
- إدارة الأقسام: create/read/update وdeactivate/reactivate. code ثابت عشان CAFETERIA تفضل مرتبطة بمصدر المبيعات الصحيح.
- Budget allocations وmanual income/expenses محفوظة في قاعدة البيانات، مع request-key protection. المصروفات ودفع المرتبات بيتشاركوا department row lock عشان محاسبين مختلفين ميصرفوش نفس الرصيد.
- Budget history محفوظة: financial entries مش بتتعدل بعد الإنشاء؛ ممكن void للمدخل اليدوي مع تسجيل مين وامتى. إلغاء income اتصرف بالفعل بيترفض، وإعادة طلب مدخل voided مش بترجعه posted.
- المبيعات بتتقرأ من نفس `food_orders` المكتملة اللي بيستخدمها `CafeteriaSalesController`. الطلب الملغي مش sale، والقراءة المتكررة مش بتعمل سجلات جديدة.
- المرتب المدفوع بيظهر expense من نفس `payroll_records`، من غير نسخة financial record تانية. المبيعات والمرتبات source rows للقراءة فقط.
- التقارير والملخصات والحسابات والتصنيفات على السيرفر لكل النتائج المطابقة، مش أول صفحة. القوائم paginated بـ25 سجل، والتقارير JSON لحد 5000 سجل مع validation error لو أكتر.
- Angular Payroll وBudget مربوطين بـFinanceService وApi/CSRF/session الموجودة. اتضاف loading/pending guards ورسائل validation/error/success وpagination وforms للإدارة. Chart.js بياخد بيانات التصنيفات من ملخص السيرفر. الـSCSS الأصلية ما اتغيرتش.
- localStorage المالي القديم ما اتقراش ولا اتعدل ولا اتمسح ولا اترفع تلقائيًا. Demo seeding بيضيف الأقسام والموظفين الأصليين من غير reset للمرتبات المعدّلة ومن غير أموال أو salaries مدفوعة وهمية.

## Database وAPI والصلاحيات

Migration جديدة واحدة: `backend/database/migrations/2026_12_12_000002_create_payroll_and_department_finance_tables.php`.

بتضيف `departments`, `employees`, `payroll_records`, `financial_records`، مع UUIDs وforeign keys وindexes وemployee/month uniqueness وactor/request-key uniqueness وحقول archive/void/payment audit. مفيش migration قديمة اتعدلت، ومفيش application database migration اتشغلت؛ الاختبارات استخدمت قواعد جديدة معزولة بس.

كل finance endpoints تحت `/api/v1` ومسموحة لـ`accounting` و`admin` فقط. `student` و`cafeteria-staff` ممنوعين، والـguests محتاجين login. Backend middleware وForm Requests بيفرضوا الصلاحيات، والـAngular بيخفي الـcontrols.

Endpoints:

- `/departments` و`/departments/{id}`: list/create/read/update؛ التعطيل بـactive flag.
- `/employees` و`/employees/{id}`: CRUD؛ DELETE بيعمل archive.
- `/payroll-records` و`/payroll-records/{id}`: generation/history/snapshot.
- `POST /payroll-records/{id}/pay`: confirmation idempotent.
- `/payroll/summary` و`/payroll/report`: filtered totals/monthly export.
- `/departments/{id}/records`: source ledger/manual entries، وDELETE للمدخل اليدوي بيعمل void.
- `/departments/{id}/summary` و`/departments/{id}/report`: budget summaries/export.

تفاصيل request/response والأكواد موجودة في [MILESTONE2_API_CONTRACT.md](MILESTONE2_API_CONTRACT.md). Finance amount inputs decimal strings بحد أقصى رقمين بعد العلامة و`99999999.99` لكل input؛ مفيش silent rounding. الردود بتحتفظ بـJSON numbers زي conventions الموجودة.

## الاختبارات الفعلية والأوامر

الـ18 backend cases الأولانيين فشلوا قبل وجود endpoints، واختبارا Angular الأولانيين أثبتوا إن الصفحات القديمة مش بتطلب API. أثناء المراجعة اختبارات إضافية كشفت malformed-array inputs وPATCH validation وreplay بعد archive؛ اتصلّحوا قبل التحقق النهائي.

من `backend/`:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
Remove-Item Env:PHASE2_MYSQL_TEST_CONFIG -ErrorAction SilentlyContinue
Remove-Item Env:PHASE3_MYSQL_TEST_CONFIG -ErrorAction SilentlyContinue
& '../tmp/phase1-tools/php84-runtime/php.exe' artisan test --compact
```

النتيجة: **102 passed, 618 assertions, 11 skipped, exit 0**. الـ11 اختبارات التزامن الاختيارية: 5 من Phase 2 و6 من Phase 3. اختبارات Phase 1/2 العادية نجحت ضمن الـsuite.

Phase 3 feature suite اتشغلت كمان على database جديدة خاصة بيها في MariaDB، من repository root:

```powershell
& './tmp/phase1-tools/php84-runtime/php.exe' './tmp/phase3-tools/run-finance-mariadb-suite.php'
```

النتيجة: **26 passed, 329 assertions, exit 0**. بتغطي employee CRUD/archive/history، الحسابات الدقيقة والـshift allowance، payroll replay/conflicts/payment/rollback، allocations/expenses/voiding، pagination/full-report totals، authorization للـroles، invalid inputs، seed preservation، والتكامل الفعلي مع checkout ثم complete/cancel من order API.

اختبارات التزامن، من `backend/` مع نفس SQLite environment المذكورة فوق وprivate isolated-server config:

```powershell
$env:PHASE3_MYSQL_TEST_CONFIG=(Resolve-Path '../tmp/phase3-tools/isolated-database.json').Path
& '../tmp/phase1-tools/php84-runtime/php.exe' vendor/bin/phpunit tests/Feature/FinanceConcurrencyTest.php --no-progress
```

النتيجة النهائية: **6 passed, 108 assertions, exit 0**. PHP workers مستقلة اتأكدنا إنها بتستنى department row lock فعلي قبل إطلاق الطلبات. السيناريوهات: duplicate payroll، duplicate allocation، مصروفين من محاسبين مختلفين، تأكيد مرتب مرتين، salary/expense contention، وincome void/expense contention.

الاختبارات دي اتنفذت فعلًا على **MariaDB 10.11.19 / InnoDB عبر pdo_mysql** على `127.0.0.1:33189` ببيانات تحت `tmp/phase3-mariadb-*`. مش Oracle MySQL 8. الـsuite بترفض port 3306 وبتراجع actual datadir، وكل test بيعمل database عشوائية خاصة بيه وبيحذفها بعده. Wrapper الـfeature suite بيتحقق من نفس العزل. في النهاية عدد test databases المتبقية كان صفر، والـinstance اتقفلت بشكل graceful واتراجع توقف الـprocess والـport.

من repository root:

```powershell
$env:CHROME_BIN='C:/Program Files/Google/Chrome/Application/chrome.exe'
npm.cmd test -- --watch=false --browsers=ChromeHeadless
npm.cmd exec -- tsc --noEmit -p tsconfig.app.json
npm.cmd exec -- tsc --noEmit -p tsconfig.spec.json
npm.cmd run build
```

النتائج: **141 Angular tests SUCCESS، وTypeScript checks الاتنين exit 0، وproduction build exit 0**. اختبارات Payroll/Budget القديمة اتكيّفت من browser storage للـAPI بنفس مجالات السلوك، واتضافت اختبارات pending/error/refresh/pagination/role visibility وservice request keys. إجمالي Angular زاد من115 لـ141؛ مفيش ملفات tests من Phase 1/2 اتعدلت.

في المراجعة الأخيرة اتضاف regression test أثبت إن refresh متأخر بعد الخروج من Budget كان بيعيد إنشاء Chart.js instances بعد تدميرها. اتضاف destroyed-state guard، واتعادت Angular suite كاملة وTypeScript checks والـbuild بعد الإصلاح.

نفس3 warnings القديمة: `payroll.scss` 4.78kB و`food-ordering.scss` 4.65kB فوق warning budget 4kB، و`logrocket` CommonJS. الـSCSS نفسها محفوظة.

اختبار HTTP فعلي من repository root:

```powershell
node tmp/phase3-tools/http-smoke.cjs
```

**26 requests passed** باستخدام Laravel HTTP server وقاعدة SQLite جديدة معزولة تحت `tmp/phase3-browser-*`. شمل session login وCSRF وCORS وaccounting payroll/budget flow وidempotency وsalary snapshots وvoid history ومنع الطالب. أول محاولة للاختبار افترضت logout204؛ الـAPI الموجودة بترجع200، واتصحح test expectation واتعادت التجربة كاملة على database جديدة ونجحت. مفيش تعديل في auth implementation.

محاولة المراجعة المرئية ما اكتملتش: browser access host غير متاح، وComputer Use رفض استخدام Chrome. بالتالي مفيش visual/browser-to-backend end-to-end pass متسجل. الـAPI والـAngular dev servers المؤقتة اتقفلت، ومفيش listeners متبقية على8000/4200/33189.

التنسيق اتطبق بـPint على PHP files الجديدة بس، وبـPrettier على ملفات Angular الخاصة بالمرحلة دي بس. أدوات التشغيل والـlogs والـprivate test configs والـsnapshots تحت `tmp/` المتجاهلة، مش ضمن source changes.

## الملفات المعدلة والجديدة

القائمة كاملة موجودة تحت، ومراجعة حفظ الشغل بتقارنها بالـsnapshot قبل Phase 3.

<!-- PHASE3_FILE_INVENTORY_START -->

**Modified (15)**

```text
README.md
backend/database/seeders/DatabaseSeeder.php
backend/routes/api.php
docs/ARCHITECTURE.md
docs/DEMO_SCRIPT.md
docs/FEATURES_AND_ROLES.md
docs/MILESTONE2_API_CONTRACT.md
docs/SUBMISSION_CHECKLIST.md
docs/TESTING.md
src/app/features/department-budget/department-budget.html
src/app/features/department-budget/department-budget.spec.ts
src/app/features/department-budget/department-budget.ts
src/app/features/payroll/payroll.html
src/app/features/payroll/payroll.spec.ts
src/app/features/payroll/payroll.ts
```

**New (30)**

```text
backend/app/Http/Controllers/Api/DepartmentController.php
backend/app/Http/Controllers/Api/DepartmentFinanceController.php
backend/app/Http/Controllers/Api/EmployeeController.php
backend/app/Http/Controllers/Api/FinanceController.php
backend/app/Http/Controllers/Api/PayrollController.php
backend/app/Http/Requests/DepartmentRequest.php
backend/app/Http/Requests/EmployeeRequest.php
backend/app/Http/Requests/FinanceRequest.php
backend/app/Http/Requests/FinancialRecordRequest.php
backend/app/Http/Requests/PayrollRequest.php
backend/app/Http/Resources/DepartmentResource.php
backend/app/Http/Resources/EmployeeResource.php
backend/app/Http/Resources/FinancialRecordResource.php
backend/app/Http/Resources/PayrollRecordResource.php
backend/app/Models/Department.php
backend/app/Models/Employee.php
backend/app/Models/FinancialRecord.php
backend/app/Models/PayrollRecord.php
backend/app/Services/DepartmentFinanceService.php
backend/app/Services/PayrollService.php
backend/database/migrations/2026_12_12_000002_create_payroll_and_department_finance_tables.php
backend/database/seeders/DepartmentFinanceSeeder.php
backend/tests/Feature/FinanceConcurrencyTest.php
backend/tests/Feature/PayrollBudgetTest.php
backend/tests/Support/finance-worker.php
docs/PHASE3_PAYROLL_BUDGET.md
src/app/core/models/finance.models.ts
src/app/core/services/finance-integration.spec.ts
src/app/core/services/finance.service.spec.ts
src/app/core/services/finance.service.ts
```

<!-- PHASE3_FILE_INVENTORY_END -->

## حدود متبقية وتعارضات التكامل

- محتاجين تطبيق الـmigration الجديدة على الـdatabase المقصودة ضمن إجراءات الفريق قبل الاستخدام. مفيش تغيير حصل في application `.env` أو database الحالية.
- Oracle MySQL المستهدف وGitHub Actions live run ما اتشغلوش. اختبارات التزامن opt-in، مش مفعلة تلقائيًا في CI. MariaDB verification مش ادعاء MySQL 8 verification.
- المراجعة المرئية للـresponsive layout وlive browser end-to-end لسه متبقية بسبب عدم إتاحة/السماح بأداة المتصفح.
- Shift allowance مبلغ شهري معتمد يدويًا؛ مفيش attendance/time-clock أو taxes/payslip PDF أو bank integration. التقارير JSON زي واجهة Ali الأصلية.
- الفترة في salary reports هي payroll month، بينما budget salary expense حسب paid_at. ملخص الميزانية الشهري يعرض حركة الشهر؛ صرف الأموال يعتمد على كل التاريخ. ده قرار موثّق، مش duplicate posting.
- المبيعات ماشية على convention الموجودة `updated_at` للطلب المكتمل؛ مفيش completed_at migration جديدة ولا تغيير في OrderService.
- التقارير محدودة بـ5000 سجل، والـsummaries بتقرأ السجلات وتجمع integer cents؛ تحسين aggregation/caching للـlarge datasets يبقى بمرحلة performance لو احتجنا.
- Retry keys في Angular محفوظة في الذاكرة طول app session؛ backend uniqueness/locks بتفضل موجودة بعد reload. Manual-entry replay بعد reload محتاج نفس المفتاح لتأكيد طلب سابق غير معروف نتيجته.
- مفيش conflict متبقّي مع Wallet/Meal Plan أو shared auth؛ اتعمل reuse لنفس API conventions والمبيعات الأصلية. لا sales table جديدة ولا wallet debit للمرتبات ولا login system إضافية.
- اتصحح كمان السطر القديم في `docs/SUBMISSION_CHECKLIST.md` اللي كان بيقول إن Payroll/Budget لسه browser-local؛ الأرقام القديمة فيه اتوسمت كتاريخ مستورد.
- Phase 4 ما بدأتش.
