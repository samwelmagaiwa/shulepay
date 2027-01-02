<?php

use App\Enums\UserRole;
use App\Http\Controllers\Accountant\AssetController;
use App\Http\Controllers\Accountant\BulkImportController;
use App\Http\Controllers\Accountant\ClearanceController;
use App\Http\Controllers\Accountant\DiscountController;
use App\Http\Controllers\Accountant\EmployeeController;
use App\Http\Controllers\Accountant\ExpenseCategoryController;
use App\Http\Controllers\Accountant\ExpenseChangeRequestController;
use App\Http\Controllers\Accountant\ExpenseController;
use App\Http\Controllers\Accountant\ExpenseSubcategoryController;
use App\Http\Controllers\Accountant\FeeStructureController;
use App\Http\Controllers\Accountant\GoodsReceiptController;
use App\Http\Controllers\Accountant\GuardianController;
use App\Http\Controllers\Accountant\InstallmentController;
use App\Http\Controllers\Accountant\InvoiceController;
use App\Http\Controllers\Accountant\PaymentController;
use App\Http\Controllers\Accountant\PaymentPromiseController;
use App\Http\Controllers\Accountant\PaymentVoucherController;
use App\Http\Controllers\Accountant\PayrollController;
use App\Http\Controllers\Accountant\PettyCashController;
use App\Http\Controllers\Accountant\PrimaryFeeCategoryController;
use App\Http\Controllers\Accountant\ReceiptController;
use App\Http\Controllers\Accountant\RefundController;
use App\Http\Controllers\Accountant\RolloverController;
use App\Http\Controllers\Accountant\StudentController;
use App\Http\Controllers\Accountant\StudentDraftController;
use App\Http\Controllers\Accountant\StudentTermBillingController;
use App\Http\Controllers\Accountant\SupplierBillController;
use App\Http\Controllers\Accountant\SupplierController;
use App\Http\Controllers\Accountant\SupplierDocumentController;
use App\Http\Controllers\Accountant\SupplierImportController;
use App\Http\Controllers\Accountant\SupplierPaymentController;
use App\Http\Controllers\Accountant\SupplierReportController;
use App\Http\Controllers\Accountant\SupplierSetupController;
use App\Http\Controllers\Ai\AiChatController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceHistoryController;
use App\Http\Controllers\Api\Exam\ClassSubjectController;
use App\Http\Controllers\Api\Exam\ExamAnalysisController;
use App\Http\Controllers\Api\Exam\ExamCommentController;
use App\Http\Controllers\Api\Exam\ExamController;
use App\Http\Controllers\Api\Exam\ExamResultController;
use App\Http\Controllers\Api\Exam\GradingScaleController;
use App\Http\Controllers\Api\Exam\MarksController;
use App\Http\Controllers\Api\Exam\ParentResultController;
use App\Http\Controllers\Api\Exam\SubjectController;
use App\Http\Controllers\Api\Exam\TeacherAssignmentController;
use App\Http\Controllers\Api\Exam\TeachingController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Auth\AccountActivationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Identity\CardController as IdentityCardController;
use App\Http\Controllers\Identity\IdentityController;
use App\Http\Controllers\Identity\ReportController as IdentityReportController;
use App\Http\Controllers\Identity\SignatureController as IdentitySignatureController;
use App\Http\Controllers\Identity\TemplateController as IdentityTemplateController;
use App\Http\Controllers\Identity\VerifyController as IdentityVerifyController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\StationaryController;
use App\Http\Controllers\Owner\BudgetController;
use App\Http\Controllers\Owner\DashboardController;
use App\Http\Controllers\Owner\DashboardLockController;
use App\Http\Controllers\Owner\UserController;
use App\Http\Controllers\Owner\UserSchoolAccessController;
use App\Http\Controllers\ParentPortal\ChildController;
use App\Http\Controllers\ParentPortal\DashboardController as ParentDashboardController;
use App\Http\Controllers\ParentPortal\StatementController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\SessionSettingController;
use App\Http\Controllers\Shared\AcademicYearController;
use App\Http\Controllers\Shared\AuditLogController;
use App\Http\Controllers\Shared\LocationController;
use App\Http\Controllers\Shared\LoginHistoryController;
use App\Http\Controllers\Shared\SchoolClassController;
use App\Http\Controllers\Shared\SchoolController;
use App\Http\Controllers\Shared\TermController;
use App\Http\Controllers\Shared\UserSettingsController;
use App\Http\Controllers\Sms\SmsController;
use App\Http\Controllers\Staff\MyPayrollController;
use App\Http\Controllers\Superadmin\PrivateFileSettingController;
use App\Http\Controllers\Superadmin\RolePermissionController;
use App\Http\Controllers\Superadmin\SuperadminUserController;
use App\Http\Controllers\Transport\FuelLogController;
use App\Http\Controllers\Transport\TransportController;
use App\Http\Controllers\Transport\VehicleDocumentController;
use App\Http\Middleware\EnsureIdentityPermission;
use App\Http\Middleware\EnsureSchoolSelected;
use Illuminate\Support\Facades\Route;

// ── Public ────────────────────────────────────────────────────
Route::get('/auth/schools', [AuthController::class, 'schools']);
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::get('/auth/me', [AuthController::class, 'me'])->middleware('auth:sanctum');

// Activating a new account: code by SMS -> enter code -> choose password
// ID card verification by QR code: no sign-in, the unguessable token is the key.
Route::get('/id-verify/{school}/{token}', IdentityVerifyController::class)->middleware('throttle:30,1');
Route::post('auth/activate/resend', [AccountActivationController::class, 'resend'])->middleware('throttle:activation-resend');
Route::post('auth/activate/verify', [AccountActivationController::class, 'verify'])->middleware('throttle:activation-verify');
Route::post('auth/activate/complete', [AccountActivationController::class, 'complete'])->middleware('throttle:20,1');
// Private uploads (student photos, supplier bills/documents, asset photos). A short-lived signed link that only
// authenticated, school-scoped responses hand out, and that only opens for the person it was made for.
Route::get('files/{path}', [PrivateFileController::class, 'show'])
    ->where('path', '.*')
    ->middleware(['signed:relative', 'throttle:private-files'])
    ->name('private-files.show');

// 2FA — public because user is not yet authenticated when calling these
Route::post('2fa/request', [TwoFactorController::class, 'request'])->middleware('throttle:twofa');
Route::post('2fa/verify', [TwoFactorController::class, 'verify'])->middleware('throttle:twofa');

Route::middleware('auth:sanctum')->group(function () {

    // Shared — all authenticated roles
    Route::apiResource('schools', SchoolController::class)->only(['index', 'show']);
    Route::apiResource('academic-years', AcademicYearController::class)->only(['index', 'show']);
    Route::apiResource('school-classes', SchoolClassController::class)->only(['index', 'show']);
    Route::apiResource('terms', TermController::class)->only(['index', 'show']);

    // Locations (Tanzania regions, districts, wards, streets)
    Route::get('locations/regions', [LocationController::class, 'regions']);
    Route::get('locations/districts', [LocationController::class, 'districts']);
    Route::get('locations/wards', [LocationController::class, 'wards']);
    Route::get('locations/streets', [LocationController::class, 'streets']);
    Route::get('locations/places', [LocationController::class, 'places']);

    // Branding — read: all authenticated; write: owner/superadmin only
    Route::get('branding', [BrandingController::class, 'show']);
    Route::post('branding', [BrandingController::class, 'update'])
        ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));
    Route::delete('branding/logo', [BrandingController::class, 'deleteLogo'])
        ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));

    // Session timeout policy — read: all authenticated (every user's idle
    // timer needs it); write: owner/superadmin only.
    Route::get('session-settings', [SessionSettingController::class, 'show']);
    Route::put('session-settings', [SessionSettingController::class, 'update'])
        ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));

    // User settings (all authenticated users)
    Route::get('settings/profile', [UserSettingsController::class, 'profile']);
    Route::put('settings/profile', [UserSettingsController::class, 'updateProfile']);
    Route::post('settings/change-password', [UserSettingsController::class, 'changePassword']);
    Route::post('settings/toggle-2fa', [UserSettingsController::class, 'toggle2fa']);
    Route::post('settings/verify-2fa-enable', [UserSettingsController::class, 'verify2faEnable'])
        ->middleware('throttle:5,15');

    // Stationary requests — teaching staff can request; finance can manage
    Route::get('stationary/items', [StationaryController::class, 'availableItems'])
        ->middleware('role:'.UserRole::guard(UserRole::teachingStaff()));
    Route::get('stationary/summary', [StationaryController::class, 'summary'])
        ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));
    Route::middleware('role:'.UserRole::guard([...UserRole::teachingStaff(), ...UserRole::financeStaff()]))->group(function () {
        Route::get('stationary', [StationaryController::class, 'index']);
        Route::post('stationary', [StationaryController::class, 'store'])
            ->middleware('role:'.UserRole::guard(UserRole::teachingStaff()));
        Route::post('stationary/{stationaryRequest}/approve', [StationaryController::class, 'approve'])
            ->middleware('role:'.UserRole::guard(UserRole::financeStaff()));
        Route::post('stationary/{stationaryRequest}/provide', [StationaryController::class, 'provide'])
            ->middleware('role:'.UserRole::guard(UserRole::financeStaff()));
        Route::post('stationary/{stationaryRequest}/reject', [StationaryController::class, 'reject'])
            ->middleware('role:'.UserRole::guard(UserRole::financeStaff()));
    });

    // ShuleAI assistant — staff only (parents never reach it); what it may look up is
    // narrowed again per role in AiToolRegistry. Throttled: every message is a paid API call.
    Route::middleware(['role:'.UserRole::guard(UserRole::attendanceMarkers()), 'throttle:30,1'])
        ->post('ai/chat', [AiChatController::class, 'chat']);

    // Attendance history — read-only, for everyone who takes or oversees registers (teaching + finance staff).
    Route::middleware(['role:'.UserRole::guard(UserRole::attendanceMarkers()), 'not_restricted:attendance.view_restricted'])->prefix('attendance/history')->group(function () {
        Route::get('/', [AttendanceHistoryController::class, 'index']);
        Route::get('pupils', [AttendanceHistoryController::class, 'pupils']);
        Route::get('absentees', [AttendanceHistoryController::class, 'absentees']);
    });

    // Exams — controllers live in App\Http\Controllers\Api\Exam.
    // These sit outside the finance-staff group below: teachers are the people who
    // enter marks, so the module cannot be reachable only by accountants.
    Route::group([], function () {
        // Entering marks: every teaching role. A teacher (and a class teacher) is limited to
        // the classes and subjects assigned to them, checked in MarksService.
        Route::middleware('role:'.UserRole::guard([...UserRole::examStaff(), UserRole::Teacher->value]))->group(function () {
            Route::get('subjects', [SubjectController::class, 'index']);
            Route::get('grading-scale', [GradingScaleController::class, 'show']);
            Route::get('class-subjects', [ClassSubjectController::class, 'index']);
            Route::get('exams/my-assignments', [TeacherAssignmentController::class, 'mine']);
            Route::get('exams', [ExamController::class, 'index']);
            Route::get('exams/{exam}', [ExamController::class, 'show'])->whereNumber('exam');
            Route::get('exams/{exam}/marks', [MarksController::class, 'show']);
            Route::put('exams/{exam}/marks', [MarksController::class, 'update']);
            Route::post('exams/{exam}/marks/submit', [MarksController::class, 'submit']);
            Route::get('exams/{exam}/marks/template', [MarksController::class, 'template']);
            Route::post('exams/{exam}/marks/import', [MarksController::class, 'import']);
        });

        // "My classes": the signed-in teacher's own pupils in their own subjects.
        Route::middleware('role:'.UserRole::guard(UserRole::assignableRoles()))->group(function () {
            Route::get('my-teaching', [TeachingController::class, 'index']);
            Route::get('my-teaching/students', [TeachingController::class, 'students']);
        });

        // Whole-class views: all subjects and all pupils. Not for plain teachers.
        Route::middleware('role:'.UserRole::guard(UserRole::examStaff()))->group(function () {
            Route::get('exams/readiness', [ExamController::class, 'readiness']);
            Route::get('exams/combined', [ExamAnalysisController::class, 'combined']);
            Route::get('exams/{exam}/progress', [ExamController::class, 'progress']);
            Route::get('exams/{exam}/analysis', [ExamAnalysisController::class, 'show']);
            Route::get('exams/{exam}/comments', [ExamCommentController::class, 'index']);
            Route::put('exams/{exam}/comments', [ExamCommentController::class, 'update']);
            Route::get('exam-comment-bands', [ExamCommentController::class, 'bands']);
            Route::get('exams/{exam}/comments/status', [ExamCommentController::class, 'status']);
            Route::post('exams/{exam}/comments/apply', [ExamCommentController::class, 'apply']);
            Route::post('exams/{exam}/comments/submit', [ExamCommentController::class, 'submit']);
            Route::get('students/{student}/exam-history', [ExamAnalysisController::class, 'history']);
            Route::get('exams/{exam}/class-results', [ExamResultController::class, 'classResults']);
            Route::get('exams/{exam}/students/{student}/report-card', [ExamResultController::class, 'reportCard']);

            // PDF rendering is CPU-heavy, throttled to bound abuse cost.
            Route::middleware('throttle:30,1')->group(function () {
                Route::get('exams/{exam}/class-results/pdf', [ExamResultController::class, 'classResultsPdf']);
                Route::get('exams/{exam}/report-cards/pdf', [ExamResultController::class, 'classReportCardsPdf']);
                Route::get('exams/{exam}/students/{student}/report-card/pdf', [ExamResultController::class, 'reportCardPdf']);
            });
        });

        // Heads of school, academic coordinators and the owner set exams up.
        Route::middleware('role:'.UserRole::guard(UserRole::examManagers()))->group(function () {
            Route::post('subjects', [SubjectController::class, 'store']);
            Route::put('subjects/{subject}', [SubjectController::class, 'update']);
            Route::delete('subjects/{subject}', [SubjectController::class, 'destroy']);
            Route::put('grading-scale', [GradingScaleController::class, 'update']);
            Route::put('class-subjects/{class}', [ClassSubjectController::class, 'sync']);
            Route::get('teacher-assignments', [TeacherAssignmentController::class, 'index']);
            Route::put('teacher-assignments/{user}', [TeacherAssignmentController::class, 'sync']);

            Route::post('exams', [ExamController::class, 'store']);
            Route::put('exams/{exam}', [ExamController::class, 'update']);
            Route::delete('exams/{exam}', [ExamController::class, 'destroy']);
            Route::post('exams/{exam}/open', [ExamController::class, 'open']);
            Route::post('exams/{exam}/marks/reopen', [MarksController::class, 'reopen']);
            Route::put('exam-comment-bands', [ExamCommentController::class, 'saveBands']);
            Route::post('exams/{exam}/comments/reopen', [ExamCommentController::class, 'reopen']);
            Route::post('exams/{exam}/remind', [ExamController::class, 'remind']);
            Route::get('exams/{exam}/mark-changes', [ExamController::class, 'markChanges']);
        });

        // Only heads of school (and the owner) approve results for parents.
        Route::middleware('role:'.UserRole::guard(UserRole::examPublishers()))->group(function () {
            Route::post('exams/{exam}/publish', [ExamController::class, 'publish']);
            Route::post('exams/{exam}/unpublish', [ExamController::class, 'unpublish']);
        });
    });

    // Identity & ID cards. Three levels: look, prepare, approve (see UserRole::identity*).
    // Decisions live under their own path: two routes sharing one URI would silently replace each other.
    Route::prefix('identity')->middleware([EnsureSchoolSelected::class, EnsureIdentityPermission::class])->group(function () {
        Route::middleware('role:'.UserRole::guard(UserRole::identityViewers()))->group(function () {
            Route::get('dashboard', [IdentityController::class, 'dashboard']);
            Route::get('people', [IdentityController::class, 'index']);
            Route::get('people/{identity}', [IdentityController::class, 'show'])->whereNumber('identity');
            Route::get('people/{identity}/preview', [IdentityCardController::class, 'preview'])->whereNumber('identity');
            Route::get('templates', [IdentityTemplateController::class, 'index']);
            Route::get('reports', [IdentityReportController::class, 'index']);
            Route::get('audit', [IdentityReportController::class, 'audit']);
        });
        Route::middleware('role:'.UserRole::guard(UserRole::identityManagers()))->group(function () {
            Route::get('candidates', [IdentityController::class, 'candidates']);
            Route::get('draft', [IdentityCardController::class, 'draft']);
            Route::post('people', [IdentityController::class, 'store']);
            Route::post('people/bulk', [IdentityController::class, 'bulk'])->middleware('throttle:10,1');
            // POST with _method-free multipart, so a photo can be replaced.
            Route::post('people/{identity}', [IdentityController::class, 'update'])->whereNumber('identity');
            Route::post('people/{identity}/cards', [IdentityCardController::class, 'issue'])->whereNumber('identity');
            Route::post('cards/print', [IdentityCardController::class, 'print'])->middleware('throttle:30,1');
            Route::post('cards/{card}/replace', [IdentityCardController::class, 'replace'])->whereNumber('card');
            Route::post('cards/{action}', [IdentityCardController::class, 'act'])->whereIn('action', ['submit', 'activate', 'lost']);
        });
        // A head of school's own signature, for the cards that head signs.
        Route::middleware('role:'.UserRole::guard(UserRole::schoolHeads()))->group(function () {
            Route::get('signature', [IdentitySignatureController::class, 'show']);
            Route::post('signature', [IdentitySignatureController::class, 'store'])->middleware('throttle:10,1');
            Route::delete('signature', [IdentitySignatureController::class, 'destroy']);
            // Signing a card that was approved without this head's signature.
            Route::post('approvals/sign', [IdentityCardController::class, 'act'])->defaults('action', 'sign');
        });
        Route::middleware('role:'.UserRole::guard(UserRole::identityApprovers()))->group(function () {
            Route::post('approvals/{action}', [IdentityCardController::class, 'act'])->whereIn('action', ['approve', 'reject', 'suspend', 'reactivate', 'revoke']);
            Route::post('templates', [IdentityTemplateController::class, 'store']);
            Route::put('templates/{template}', [IdentityTemplateController::class, 'update']);
            Route::delete('templates/{template}', [IdentityTemplateController::class, 'destroy']);
        });
    });

    // Teaching staff — attendance + notifications
    // All roles that can mark or view attendance (teaching staff + finance staff)
    Route::middleware(['role:'.UserRole::guard(UserRole::teachingStaff()), 'not_restricted:attendance.view_restricted'])->group(function () {
        Route::get('attendance/register', [AttendanceController::class, 'getRegister']);
        Route::post('attendance/bulk-mark', [AttendanceController::class, 'bulkMark']);
        Route::get('attendance/summary', [AttendanceController::class, 'summary']);
        Route::get('attendance/student-report', [AttendanceController::class, 'studentReport']);
    });

    // Notifications — all authenticated staff except parent
    Route::middleware('role:'.UserRole::guard([
        ...UserRole::teachingStaff(),
        ...UserRole::financeStaff(),
        UserRole::Teacher->value,
    ]))->group(function () {
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllRead']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);
    });

    // Self-service payslips — any staff member views only their own entries
    Route::middleware('role:'.UserRole::guard([
        ...UserRole::teachingStaff(),
        ...UserRole::financeStaff(),
        UserRole::Teacher->value,
    ]))->prefix('my-payroll')->group(function () {
        Route::get('/', [MyPayrollController::class, 'index']);
        Route::get('/annual', [MyPayrollController::class, 'annualStatement']);
        Route::get('/{payroll}', [MyPayrollController::class, 'show']);
        Route::get('/{payroll}/slip', [MyPayrollController::class, 'downloadSlip']);
    });

    // Finance staff — accountant / owner / superadmin
    Route::middleware('role:'.UserRole::guard(UserRole::financeStaff()))->group(function () {

        // Dashboard
        Route::get('dashboard/stats', [DashboardController::class, 'stats']);
        // Read-only list behind the "Not linked to a class" fee figure.
        Route::get('dashboard/unassigned-fees', [DashboardController::class, 'unassignedFees']);

        // Per-user dashboard privacy lock. Every action resolves the acting
        // user's own lock, so one user can never reach another's.
        Route::get('dashboard/lock', [DashboardLockController::class, 'status']);
        Route::post('dashboard/lock', [DashboardLockController::class, 'store']);
        Route::post('dashboard/lock/unlock', [DashboardLockController::class, 'unlock']);
        Route::post('dashboard/lock/deactivate', [DashboardLockController::class, 'deactivate']);
        Route::delete('dashboard/lock', [DashboardLockController::class, 'destroy']);

        // Students — custom routes MUST precede apiResource to avoid {student} capturing them
        Route::post('students/register', [StudentController::class, 'register']);
        Route::get('students/next-admission-number', [StudentController::class, 'nextAdmissionNumber']);
        Route::get('students/discounted-by-class', [StudentController::class, 'discountedByClass']);
        // Read-only: students registered more than once, worst first.
        Route::get('students/duplicates', [StudentController::class, 'duplicates']);
        Route::put('students/{student}/full', [StudentController::class, 'updateFull']);
        // What deleting this student would leave behind — read by the confirm dialog.
        Route::get('students/{student}/deletion-preview', [StudentController::class, 'deletionPreview']);
        // Term-by-term billing behind the Edit Student wizard's last step: read
        // the student's invoices and payments, then update them in one go.
        Route::get('students/{student}/term-billing', [StudentTermBillingController::class, 'show']);
        Route::put('students/{student}/term-billing', [StudentTermBillingController::class, 'update']);
        Route::apiResource('students', StudentController::class);

        // Student Drafts (auto-save during registration)
        Route::apiResource('student-drafts', StudentDraftController::class);

        // Guardians
        Route::apiResource('guardians', GuardianController::class);

        // Fee Structures
        Route::apiResource('fee-structures', FeeStructureController::class);

        // Defined Primary Fees (Std 4-6 category amounts)
        Route::get('primary-fee-categories', [PrimaryFeeCategoryController::class, 'index']);
        Route::put('primary-fee-categories', [PrimaryFeeCategoryController::class, 'update']);
        // Editing the fees needs the user's own password first
        Route::post('primary-fee-categories/unlock', [PrimaryFeeCategoryController::class, 'unlock'])->middleware('throttle:20,1');
        Route::delete('primary-fee-categories/unlock', [PrimaryFeeCategoryController::class, 'lock']);

        // Discounts
        Route::apiResource('discounts', DiscountController::class)->only(['index', 'store', 'destroy']);

        // Invoices
        // generate can create invoices across many students at once — throttled
        // to bound how often that expensive bulk write can be triggered.
        Route::post('invoices/generate-preview', [InvoiceController::class, 'generatePreview']);
        Route::post('invoices/generate', [InvoiceController::class, 'generate'])->middleware('throttle:20,1');
        // Invoices whose student was deleted. Listed and cleared deliberately
        // rather than destroyed with the student, so a record of collected money
        // is never removed as a side effect.
        Route::get('invoices/orphaned', [InvoiceController::class, 'orphaned']);
        Route::delete('invoices/orphaned', [InvoiceController::class, 'purgeOrphaned']);
        // Every invoice matching a status filter (Partial/Unpaid), printed as one
        // document, one batch (<=150) per request. Heavier than a single receipt,
        // so a tighter throttle than the single-document downloads above.
        Route::get('invoices/bulk-receipt', [ReceiptController::class, 'bulkByStatus'])->middleware('throttle:10,1');
        // Fast count-only check the frontend calls before printing (and on every
        // filter change) — cheap enough to allow more often than the render itself.
        Route::get('invoices/bulk-receipt/count', [ReceiptController::class, 'bulkByStatusCount'])->middleware('throttle:60,1');

        // MUST stay below the routes above: apiResource registers
        // invoices/{invoice}, which would otherwise capture "orphaned"/"bulk-receipt" as an id.
        Route::apiResource('invoices', InvoiceController::class)->only(['index', 'show', 'update']);

        // Payments
        // update/destroy correct a mis-recorded payment; destroy is superadmin-only
        // and soft-deletes, so a reversal stays visible in the audit trail.
        Route::apiResource('payments', PaymentController::class)->only(['index', 'store', 'update', 'destroy']);

        // Receipts — PDF rendering is CPU-heavy, throttled to bound abuse cost.
        Route::get('receipts/{receipt}/download', [ReceiptController::class, 'download'])->middleware('throttle:30,1');
        Route::get('students/{student}/statement-receipt', [ReceiptController::class, 'downloadStatement'])->middleware('throttle:30,1');

        // Refunds
        Route::apiResource('refunds', RefundController::class)->only(['index', 'store', 'destroy']);

        // Installment plans
        Route::post('installments/bulk-by-class', [InstallmentController::class, 'bulkByClass']);
        Route::apiResource('installments', InstallmentController::class)->only(['index', 'store', 'show']);
        Route::post('installments/{installment}/mark-paid', [InstallmentController::class, 'markPaid']);

        // Payment promises (debt management)
        Route::apiResource('payment-promises', PaymentPromiseController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Fee clearance
        Route::post('clearance/issue', [ClearanceController::class, 'issue']);
        Route::get('clearance/check', [ClearanceController::class, 'check']);

        // Academic year rollover
        Route::get('rollover/preview', [RolloverController::class, 'preview']);
        Route::post('rollover/execute', [RolloverController::class, 'execute']);

        // Bulk student import
        Route::get('bulk-import/template', [BulkImportController::class, 'template']);
        Route::post('bulk-import/preview', [BulkImportController::class, 'preview']);
        Route::post('bulk-import/import', [BulkImportController::class, 'import']);

        // ── Phase 2: Expenses & Accounting ────────────────────────

        // Expense Categories
        Route::apiResource('expense-categories', ExpenseCategoryController::class)->except(['show']);
        // Optional second level under a category
        Route::post('expense-categories/{expenseCategory}/subcategories', [ExpenseSubcategoryController::class, 'store'])->middleware('throttle:60,1');
        Route::put('expense-subcategories/{subcategory}', [ExpenseSubcategoryController::class, 'update'])->middleware('throttle:60,1');
        Route::delete('expense-subcategories/{subcategory}', [ExpenseSubcategoryController::class, 'destroy'])->middleware('throttle:60,1');

        // Expenses
        Route::apiResource('expenses', ExpenseController::class);
        Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve'])
            ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));
        Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject'])
            ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));
        Route::get('expense-change-requests', [ExpenseChangeRequestController::class, 'index']);
        Route::post('expense-change-requests/{changeRequest}/approve', [ExpenseChangeRequestController::class, 'approve'])
            ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));
        Route::post('expense-change-requests/{changeRequest}/reject', [ExpenseChangeRequestController::class, 'reject'])
            ->middleware('role:'.UserRole::guard(UserRole::adminStaff()));

        // Payment vouchers (supplier payment / expense / payroll) — a printable A4 page
        Route::get('vouchers/{type}/{id}', [PaymentVoucherController::class, 'download'])
            ->whereNumber('id')->middleware('throttle:30,1');

        // Petty Cash
        Route::get('petty-cash/balance', [PettyCashController::class, 'balance']);
        Route::apiResource('petty-cash', PettyCashController::class)->only(['index', 'store']);

        // Employees & Payroll
        Route::get('employees/active', [EmployeeController::class, 'active']);
        Route::apiResource('employees', EmployeeController::class);
        Route::post('payroll/bulk-generate', [PayrollController::class, 'bulkGenerate']);
        Route::get('payroll/rates', [PayrollController::class, 'getRates']);
        Route::put('payroll/rates', [PayrollController::class, 'updateRates']);
        Route::get('payroll/report/monthly', [PayrollController::class, 'monthlySummary']);
        Route::get('payroll/report/annual/{employee}', [PayrollController::class, 'annualStatement']);
        Route::apiResource('payroll', PayrollController::class)->only(['index', 'store', 'show']);
        Route::post('payroll/{payroll}/mark-paid', [PayrollController::class, 'markPaid']);
        Route::get('payroll/{payroll}/slip', [PayrollController::class, 'downloadSlip']);

        // Suppliers
        // (static paths first; approvals are the owner's alone)
        $owner = 'role:'.UserRole::guard(UserRole::adminStaff());
        Route::get('suppliers/overview', [SupplierReportController::class, 'overview']);
        Route::get('suppliers/reports/aging', [SupplierReportController::class, 'aging']);
        Route::get('suppliers/reports/spend', [SupplierReportController::class, 'spend']);
        Route::get('suppliers/reports/tax', [SupplierReportController::class, 'tax']);
        Route::get('suppliers/import/template', [SupplierImportController::class, 'template']);
        Route::post('suppliers/import', [SupplierImportController::class, 'import']);
        Route::get('suppliers/vendors', [SupplierImportController::class, 'vendors']);
        Route::post('suppliers/vendors/link', [SupplierImportController::class, 'linkVendor']);
        Route::get('suppliers/categories', [SupplierSetupController::class, 'categories']);
        Route::post('suppliers/categories', [SupplierSetupController::class, 'storeCategory']);
        Route::put('suppliers/categories/{category}', [SupplierSetupController::class, 'updateCategory']);
        Route::delete('suppliers/categories/{category}', [SupplierSetupController::class, 'destroyCategory']);
        Route::get('suppliers/settings', [SupplierSetupController::class, 'settings']);
        Route::get('suppliers/permissions', [SupplierSetupController::class, 'permissions']);
        Route::put('suppliers/settings', [SupplierSetupController::class, 'updateSettings'])->middleware($owner);
        Route::get('suppliers/documents', [SupplierDocumentController::class, 'index']);
        Route::post('suppliers/documents', [SupplierDocumentController::class, 'store']);
        Route::delete('suppliers/documents/{document}', [SupplierDocumentController::class, 'destroy']);
        Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement']);
        Route::get('suppliers/{supplier}/statement/pdf', [SupplierController::class, 'statementPdf']);
        Route::get('suppliers/{supplier}/wht-suggestion', [SupplierController::class, 'whtSuggestion']);
        Route::post('suppliers/{supplier}/status', [SupplierController::class, 'setStatus']);
        Route::post('suppliers/{supplier}/merge', [SupplierController::class, 'merge']);
        Route::apiResource('suppliers', SupplierController::class);

        Route::get('supplier-bills', [SupplierBillController::class, 'index']);
        Route::post('supplier-bills', [SupplierBillController::class, 'store']);
        Route::get('supplier-bills/{bill}', [SupplierBillController::class, 'show']);
        Route::put('supplier-bills/{bill}', [SupplierBillController::class, 'update']);
        Route::post('supplier-bills/{bill}/attachment', [SupplierBillController::class, 'attach']);
        Route::post('supplier-bills/{bill}/cancel', [SupplierBillController::class, 'cancel']);
        Route::post('supplier-bills/{bill}/approve', [SupplierBillController::class, 'approve']);
        Route::post('supplier-bills/{bill}/reject', [SupplierBillController::class, 'reject']);

        Route::get('supplier-payments', [SupplierPaymentController::class, 'index']);
        Route::post('supplier-payments', [SupplierPaymentController::class, 'store']);
        Route::post('supplier-payments/{payment}/approve', [SupplierPaymentController::class, 'approve']);
        Route::post('supplier-payments/{payment}/reject', [SupplierPaymentController::class, 'reject']);
        Route::post('supplier-payments/{payment}/void', [SupplierPaymentController::class, 'void']);

        Route::get('goods-receipts', [GoodsReceiptController::class, 'index']);
        Route::post('goods-receipts', [GoodsReceiptController::class, 'store']);
        Route::get('goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show']);
        Route::post('goods-receipts/{goodsReceipt}/void', [GoodsReceiptController::class, 'void']);

        // Assets — custom routes MUST precede apiResource
        Route::get('assets/next-tag', [AssetController::class, 'nextTag']);
        Route::post('assets/{asset}/dispose', [AssetController::class, 'dispose']);
        Route::apiResource('assets', AssetController::class);

        // Budgets
        Route::apiResource('budgets', BudgetController::class);
        Route::delete('budgets/{budget}/items/{item}', [BudgetController::class, 'destroyItem']);
        Route::post('budgets/{budget}/activate', [BudgetController::class, 'activate']);
        Route::post('budgets/{budget}/close', [BudgetController::class, 'close']);

        // ── Phase 3: Reports & Financial Statements ───────────────
        Route::prefix('reports')->group(function () {
            Route::get('collections', [ReportController::class, 'collections']);
            Route::get('debtor-aging', [ReportController::class, 'debtorAging']);
            Route::get('by-class', [ReportController::class, 'byClass']);
            Route::get('expenses-vs-collections', [ReportController::class, 'expensesVsCollections']);
            Route::get('income-statement', [ReportController::class, 'incomeStatement']);
            Route::get('balance-sheet', [ReportController::class, 'balanceSheet']);
            Route::get('cash-flow', [ReportController::class, 'cashFlow']);
            Route::get('student-statement', [ReportController::class, 'studentStatement']);
            // Same figures as the locked dashboard cards, in a spreadsheet — gated
            // too, or the lock is bypassable via the card's own print button.
            Route::get('outstanding-debts/xlsx', [ReportController::class, 'exportOutstandingDebtsXlsx'])
                ->middleware('dashboard.unlocked');
            Route::get('{type}/pdf', [ReportController::class, 'exportPdf']);
            Route::get('{type}/excel', [ReportController::class, 'exportExcel']);
            Route::get('{type}/xlsx', [ReportController::class, 'exportReportXlsx']);
        });

        // ── Phase 4: SMS ──────────────────────────────────────────
        // Each call can message many recipients and costs real money per SMS —
        // throttled tighter than the default API limit to bound abuse cost.
        Route::post('sms/blast', [SmsController::class, 'blast'])->middleware('throttle:10,1');
        Route::post('sms/reminder', [SmsController::class, 'reminder'])->middleware('throttle:10,1');
        Route::get('sms/logs', [SmsController::class, 'logs']);

        // ── Phase 5: Academics & Missing Modules ──────────────────
        // (The old apiResource('attendances') was removed: the controller has none of its methods, so every
        // one of those routes could only answer 500. Registers go through attendance/register and bulk-mark.)

        // Transport
        Route::prefix('transport')->group(function () {
            Route::get('vehicles', [TransportController::class, 'vehicles']);
            Route::post('vehicles', [TransportController::class, 'storeVehicle']);
            Route::put('vehicles/{vehicle}', [TransportController::class, 'updateVehicle']);
            Route::delete('vehicles/{vehicle}', [TransportController::class, 'deleteVehicle']);
            Route::get('routes', [TransportController::class, 'routes']);
            Route::post('routes', [TransportController::class, 'storeRoute']);
            Route::put('routes/{route}', [TransportController::class, 'updateRoute']);
            Route::get('subscriptions', [TransportController::class, 'subscriptions']);
            Route::post('subscriptions', [TransportController::class, 'subscribe']);
            Route::delete('subscriptions/{subscription}', [TransportController::class, 'unsubscribe']);
            Route::get('vehicles/{vehicle}/maintenance', [TransportController::class, 'maintenance']);
            Route::post('vehicles/{vehicle}/maintenance', [TransportController::class, 'storeMaintenance']);
            Route::get('summary', [TransportController::class, 'vehicleSummary']);

            // Vehicle documents (insurance, licence, inspection...) with expiry alerts.
            Route::get('documents/alerts', [VehicleDocumentController::class, 'alerts']);
            Route::get('vehicles/{vehicle}/documents', [VehicleDocumentController::class, 'index']);
            Route::post('vehicles/{vehicle}/documents', [VehicleDocumentController::class, 'store']);
            Route::put('documents/{document}', [VehicleDocumentController::class, 'update']);
            Route::delete('documents/{document}', [VehicleDocumentController::class, 'destroy']);

            // Fuel logs.
            Route::get('fuel/summary', [FuelLogController::class, 'fleet']);
            Route::get('fuel/from-expenses', [FuelLogController::class, 'fromExpenses']);
            Route::get('vehicles/{vehicle}/fuel', [FuelLogController::class, 'index']);
            Route::post('vehicles/{vehicle}/fuel', [FuelLogController::class, 'store']);
            Route::put('fuel/{log}', [FuelLogController::class, 'update']);
            Route::delete('fuel/{log}', [FuelLogController::class, 'destroy']);
        });

        // Inventory (consumables + fixed assets)
        Route::prefix('inventory')->group(function () {
            Route::get('next-tag', [InventoryController::class, 'nextTag']);
            Route::get('items', [InventoryController::class, 'index']);
            Route::post('items', [InventoryController::class, 'store']);
            Route::put('items/{item}', [InventoryController::class, 'update']);
            Route::delete('items/{item}', [InventoryController::class, 'destroy']);
            Route::post('items/{item}/dispose', [InventoryController::class, 'dispose']);
            Route::get('items/{item}/transactions', [InventoryController::class, 'transactions']);
            Route::post('items/{item}/transaction', [InventoryController::class, 'transaction']);
            Route::get('items/{item}/staff-usage', [InventoryController::class, 'staffUsage']);
            Route::get('summary', [InventoryController::class, 'summary']);
        });
    });

    // Admin staff — owner / superadmin
    Route::middleware('role:'.UserRole::guard(UserRole::adminStaff()))->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('login-history', [LoginHistoryController::class, 'index']);

        // School management — owner can create/update/delete/toggle schools
        Route::post('schools', [SchoolController::class, 'store']);
        Route::put('schools/{school}', [SchoolController::class, 'update']);
        Route::patch('schools/{school}', [SchoolController::class, 'update']);
        Route::delete('schools/{school}', [SchoolController::class, 'destroy']);
        Route::patch('schools/{school}/toggle-status', [SchoolController::class, 'toggleStatus']);

        // User management
        Route::get('users', [UserController::class, 'index']);
        Route::get('users/teaching-options', [UserController::class, 'teachingOptions']);
        Route::post('users', [UserController::class, 'store']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::patch('users/{user}', [UserController::class, 'update']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);

        // Multi-school access management
        Route::get('user-school-access/{user}', [UserSchoolAccessController::class, 'show']);
        Route::post('user-school-access', [UserSchoolAccessController::class, 'grant']);
        Route::delete('user-school-access/{user}/{school}', [UserSchoolAccessController::class, 'revoke']);
    });

    // School classes — owner and academic coordinators (the exam module sets classes and streams up).
    // Every action checks the class's school against the user's schools in SchoolClassController.
    Route::middleware('role:'.UserRole::guard(UserRole::classKeepers()))->group(function () {
        Route::post('school-classes', [SchoolClassController::class, 'store']);
        Route::put('school-classes/{schoolClass}', [SchoolClassController::class, 'update']);
        Route::patch('school-classes/{schoolClass}', [SchoolClassController::class, 'update']);
        Route::delete('school-classes/{schoolClass}', [SchoolClassController::class, 'destroy']);
    });

    // Finance staff — academic year & term management. Accountants set up the
    // school calendar (terms already worked this way); academic years used to
    // be owner/superadmin-only here while the frontend route + nav let
    // accountants open the page anyway, leaving Add/Edit/Delete buttons that
    // would 403. Moved into the same group as terms for consistency.
    Route::middleware('role:'.UserRole::guard(UserRole::calendarKeepers()))->group(function () {
        Route::post('academic-years', [AcademicYearController::class, 'store']);
        Route::put('academic-years/{academicYear}', [AcademicYearController::class, 'update']);
        Route::patch('academic-years/{academicYear}', [AcademicYearController::class, 'update']);
        Route::delete('academic-years/{academicYear}', [AcademicYearController::class, 'destroy']);

        Route::post('terms', [TermController::class, 'store']);
        Route::put('terms/{term}', [TermController::class, 'update']);
        Route::patch('terms/{term}', [TermController::class, 'update']);
        Route::delete('terms/{term}', [TermController::class, 'destroy']);
    });

    // Superadmin — roles, permissions & user management
    Route::middleware('role:superadmin')->prefix('superadmin')->group(function () {
        // Roles & permissions
        Route::get('roles', [RolePermissionController::class, 'index']);
        Route::post('roles', [RolePermissionController::class, 'store']);
        Route::delete('roles/{role}', [RolePermissionController::class, 'destroy']);
        Route::put('roles/{role}/permissions', [RolePermissionController::class, 'syncPermissions']);
        Route::get('permissions', [RolePermissionController::class, 'permissions']);

        // User management
        Route::get('users', [SuperadminUserController::class, 'index']);
        Route::post('users', [SuperadminUserController::class, 'store']);
        Route::get('users/{user}', [SuperadminUserController::class, 'show']);
        Route::put('users/{user}', [SuperadminUserController::class, 'update']);
        Route::delete('users/{user}', [SuperadminUserController::class, 'destroy']);
        Route::post('users/{user}/deactivate', [SuperadminUserController::class, 'deactivate']);
        Route::post('users/{user}/reactivate', [SuperadminUserController::class, 'reactivate']);
        Route::post('users/{user}/activation-code', [SuperadminUserController::class, 'activationCode'])->middleware('throttle:10,1');
        Route::put('users/{user}/permissions', [SuperadminUserController::class, 'syncPermissions']);
        Route::put('users/{user}/restrict', [SuperadminUserController::class, 'restrictPermissions']);

        // Signed links to private uploads: lifetime, browser cache, rate limit, on/off.
        Route::get('private-file-settings', [PrivateFileSettingController::class, 'show']);
        Route::put('private-file-settings', [PrivateFileSettingController::class, 'update']);
    });

    // Parent portal — read-only, own children only
    Route::middleware('role:parent')->prefix('parent')->group(function () {
        Route::get('dashboard', [ParentDashboardController::class, 'index']);
        Route::get('attendance', [ParentDashboardController::class, 'attendance']);
        // Own children's receipts. The staff receipt route is role-gated, so a
        // parent needs this scoped equivalent to get their own proof of payment.
        Route::get('receipts/{receipt}', [ParentDashboardController::class, 'receipt'])
            ->middleware('throttle:30,1');
        Route::get('students/{student}/statement-receipt', [ParentDashboardController::class, 'studentStatement'])
            ->middleware('throttle:30,1');
        Route::get('children', [ChildController::class, 'index']);
        Route::get('children/{student}', [ChildController::class, 'show'])
            ->middleware('parent.owns_student');
        Route::get('statement', [StatementController::class, 'index']);
        // PDF rendering is CPU-heavy, throttled to bound abuse cost.
        Route::get('statement/pdf', [StatementController::class, 'download'])->middleware('throttle:30,1');

        // Published exam results for the parent's own children.
        Route::group([], function () {
            Route::get('exam-results', [ParentResultController::class, 'index']);
            Route::get('exam-results/{exam}', [ParentResultController::class, 'show']);
            Route::get('exam-results/{exam}/pdf', [ParentResultController::class, 'pdf'])->middleware('throttle:30,1');
        });
    });
});
