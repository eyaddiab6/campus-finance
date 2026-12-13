"""Generate the reviewed three-page academic report from genuine cropped evidence.

Development-only dependencies: reportlab, pillow. Run from repository root.
Screenshots must be real sample runs; this script does not fabricate UI evidence.
"""
from pathlib import Path
from reportlab.lib import colors
from reportlab.lib.enums import TA_LEFT
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, Image, PageBreak

ROOT = Path(__file__).resolve().parents[1]
DOCS = ROOT / 'docs'
styles = getSampleStyleSheet()
styles.add(ParagraphStyle(name='ReportBody', fontName='Helvetica', fontSize=10, leading=14, spaceAfter=9))
styles.add(ParagraphStyle(name='ReportSmall', fontName='Helvetica', fontSize=8.3, leading=11, spaceAfter=6))
styles.add(ParagraphStyle(name='ReportTitle', fontName='Helvetica-Bold', fontSize=25, leading=29, textColor=colors.HexColor('#173b63'), spaceAfter=12))
styles.add(ParagraphStyle(name='ReportHeading', fontName='Helvetica-Bold', fontSize=13, leading=17, textColor=colors.HexColor('#173b63'), spaceBefore=9, spaceAfter=7))
story = []

def p(text, small=False):
    story.append(Paragraph(text, styles['ReportSmall' if small else 'ReportBody']))

def heading(text):
    story.append(Paragraph(text, styles['ReportHeading']))

def table(rows, widths):
    content = [[Paragraph(str(c), styles['ReportSmall']) for c in row] for row in rows]
    t = Table(content, colWidths=widths, hAlign='LEFT')
    t.setStyle(TableStyle([('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#edf3f9')),
                           ('VALIGN', (0, 0), (-1, -1), 'TOP'),
                           ('LINEBELOW', (0, 0), (-1, 0), .6, colors.HexColor('#9bb0c8')),
                           ('BOTTOMPADDING', (0, 0), (-1, -1), 7),
                           ('TOPPADDING', (0, 0), (-1, -1), 6)]))
    story.append(t)

def footer(canvas, doc):
    canvas.saveState()
    canvas.setStrokeColor(colors.HexColor('#c5d2e0'))
    canvas.line(42, 41, A4[0]-42, 41)
    canvas.setFont('Helvetica', 8)
    canvas.setFillColor(colors.HexColor('#526174'))
    canvas.drawString(42, 28, 'GIU | ICS 511 | Campus Finance | Milestone 2 | 13 December 2026')
    canvas.drawRightString(A4[0]-42, 28, f'{doc.page} / 3')
    canvas.restoreState()

p('GERMAN INTERNATIONAL UNIVERSITY - ICS 511 WEB PROGRAMMING', True)
story.append(Paragraph('Campus Finance', styles['ReportTitle']))
p('<b>Milestone 2: Full-stack finance and cafeteria management</b><br/>Team name: Campus Finance. Winter Semester 2026.')
heading('1. Team and application idea')
table([['Member / ownership', 'University ID', 'University email'],
       ['Eyad - authentication, profiles, tuition invoices and payment history', '16009022', 'eyad.diab@student.giu-uni.de'],
       ['Yassin - wallet, food catalog/cart/checkout, orders and meal plans', '16004778', 'Yasin.ebaid@student.giu-uni.de'],
       ['Ali - employees/payroll, department budgets and cafeteria management', '16001570', 'aley.azmi@student.giu-uni.de']], [225, 78, 208])
p('Identifiers are copied from the existing final Milestone 1 report; integration work preserves the team\'s shared design and contribution history.', True)
p('The application joins student fee administration and cafeteria purchases with employee payroll and department accounting. Four roles use one Angular frontend, one Laravel backend and one MySQL database. Financial operations are academic simulations: no bank, card processor or salary transfer is connected.')
heading('2. Design and roles')
p('Angular 22 standalone components, TypeScript, Tailwind v4/SCSS and Chart.js provide lazy routes, validated forms, loading/error/success states, filters and pagination. Laravel 13/PHP 8.4 exposes /api/v1 through controllers, form requests, resources and transaction services. Sanctum provides shared cookie authentication; backend role middleware and ownership checks enforce access independently of Angular guards.')
p('Students see their own fees, receipts, wallet, menu, orders and subscriptions. Accounting manages tuition confirmations, employees, payroll and department finances. Cafeteria staff manage the shared order queue. Admin has accounting/cafeteria management access; public registration always creates a student.')
heading('3. Data storage and user experience')
p('MySQL/InnoDB stores users, password hashes, wallets and transactions, food orders/items, plans/subscriptions, invoices/payment receipts, departments, employees, salary snapshots and financial records. Fifteen Laravel migrations define keys and relationships. Server-owned state survives refresh and avoids conflicting browser balances.')
p('An HttpOnly cookie carries the session ID; session data and the temporary cart stay on the server. A readable XSRF token supplies request headers. Laravel initializes the allowlisted food-preference cookie; optional fake avatar/card-suffix metadata is tab-local sessionStorage. Financial state and passwords are never client-persisted. The session cart supports the server-session bonus and isolates temporary baskets between sign-ins.')
story.append(PageBreak())

heading('4. Shared financial design and sample runs')
p('Money calculations use integer cents. Checkout commits one wallet debit, transaction and order atomically. Meal subscriptions use wallet payment and create no duplicate unpaid invoice. Persisted UUID request keys and row locks protect retries and contention. Invoice receipts are immutable; budget reports derive completed sales and paid salaries from original sources rather than copying them.', True)
for name, caption in [('staff-desktop.png', 'Figure 1. Genuine Cafeteria Staff run: three shared orders, one pending; completed revenue is 120.00 EGP and excludes cancelled/pending orders.'),
                      ('budget-desktop.png', 'Figure 2. Genuine Accounting run: income 10,120.00 EGP, expenses 6,000.10 EGP and balance 4,119.90 EGP; original sale and salary sources are retained.')]:
    image_path = DOCS / 'screenshots' / 'phase6' / name
    if not image_path.is_file():
        raise RuntimeError(f'Missing genuine screenshot: {image_path}')
    story.append(Image(str(image_path), width=485, height=291))
    p(caption + ' Synthetic data; browser chrome/DevTools were cropped from the original capture.', True)
story.append(PageBreak())

heading('5. Testing, defects and fixes')
p('Verification used isolated Oracle MySQL Community 8.4.13/InnoDB with identity/ownership guards. Tests created disposable schemas and preserved the application database and previous work. Clean npm and Composer installations were exercised in a separate source copy; platform requirements passed on PHP 8.4.28 with Node 24.21.0/npm 11.19.0.')
table([['Executed verification', 'Actual result'],
       ['Full Laravel suite on Oracle MySQL', '165 passed; 1115 assertions; 21 opt-in cases skipped'],
       ['All optional real-concurrency cases, separate guarded runs', 'Phase 2: 5; Phase 3: 6; Phase 4: 6; Phase 5: 4. All 21 passed /433 assertions'],
       ['Complete Angular Jasmine/Karma suite', '215 SUCCESS on Chrome Headless 158; clean-copy suite also passed'],
       ['Production / TypeScript / PHP syntax', 'Build exit 0, zero warnings; app/spec tsc exit 0; 137 PHP files passed'],
       ['Database and HTTP integration', '15 migrations; seed twice without duplicates; 85 +19 +5 actual HTTP requests passed; 3 diagnostic unit tests']], [270, 241])
p('Regression tests exposed missing profile deletion and server-first preference-cookie initialization; both were repaired. Only unused student accounts can be deleted with current-password confirmation; any wallet/history returns 409 to retain financial audit records. Cart and salary-table presentation were extracted without changing financial logic; unchanged style budgets now pass. The UMD-only LogRocket package has one documented CommonJS exception. Authenticated guest-route HTML redirects were replaced by JSON 409 and an Angular Profile redirect; the clipped 800px invoice filter now wraps. Tests cover validation, authorization, ownership, cents, replay and contention.')
heading('6. Performance and monitoring case study')
p('The official milestone permits three metrics of our choice. Angular emits API request, checkout and meal-plan activation duration with only fixed success/error labels. Actual native Chrome mobile samples (390x844, no throttling, local production build) were API refresh 1308ms, wallet checkout 1302ms and meal activation 3475ms. They are single local samples under concurrent verification, not p50/p95 field data or a controlled before/after improvement.')
p('Additional Home diagnostics at desktop 1397x655 measured LCP 1060ms, CLS 0.0069 and a 24ms Event Timing interaction sample. Meal Plans/Food Store still showed dynamic-content layout shifts. A five-probe health-only sample median changed from 196ms to 108ms after per-process OPcache; the first cold request was slower (1027ms). This is not a controlled application benchmark. Full methodology is in PERFORMANCE_CASE_STUDY.md.')
p('LogRocket is disabled until a genuine App ID and explicit synthetic-only deployment opt-in are supplied. DOM/network/console and raw exception capture are disabled; opaque session UUID plus role, fixed duration events and generic errors are permitted. No actual dashboard or remote recording is claimed. Owner account setup and genuine dashboard screenshots remain required.')
heading('7. Submission status and limitations')
p('Source, setup guides, API/design documentation, test evidence, traceability and the timed two-minute video run sheet are prepared. The actual video, LogRocket dashboard evidence, approved Git staging/completion of the pending merge, push/remote CI and accessible Drive/sheet submission remain owner actions. The email-confirmation bonus is not implemented. The official PDF prints 12 December 2026; verify late-submission arrangements. No extension, upload or remote CI pass is assumed.', True)

doc = SimpleDocTemplate(str(DOCS / 'MILESTONE2_FINAL_REPORT.pdf'), pagesize=A4,
                        rightMargin=42, leftMargin=42, topMargin=37, bottomMargin=53,
                        title='Campus Finance - Milestone 2 Final Project Report', author='Campus Finance team')
doc.build(story, onFirstPage=footer, onLaterPages=footer)
print('Generated docs/MILESTONE2_FINAL_REPORT.pdf; verify exactly three pages and inspect rendered output.')
