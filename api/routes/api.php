<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\Admin\AssistantController as AdminAssistantController;
use App\Http\Controllers\Api\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Api\Admin\CashOrderController as AdminCashOrderController;
use App\Http\Controllers\Api\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\Api\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Api\Admin\InvoiceController as AdminInvoiceController;
use App\Http\Controllers\Api\Admin\InvoicingSettingsController as AdminInvoicingSettingsController;
use App\Http\Controllers\Api\Admin\LessonController as AdminLessonController;
use App\Http\Controllers\Api\Admin\ModuleController as AdminModuleController;
use App\Http\Controllers\Api\Admin\NewsController as AdminNewsController;
use App\Http\Controllers\Api\Admin\NewsletterController as AdminNewsletterController;
use App\Http\Controllers\Api\Admin\OfferController as AdminOfferController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\PartnerController as AdminPartnerController;
use App\Http\Controllers\Api\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\Admin\StatsController as AdminStatsController;
use App\Http\Controllers\Api\Admin\StudentController as AdminStudentController;
use App\Http\Controllers\Api\Admin\TemplateSettingsController as AdminTemplateSettingsController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AttachmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\ChecklistController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\CompanyDirectoryController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\CourseDocumentController;
use App\Http\Controllers\Api\CourseFileController;
use App\Http\Controllers\Api\CourseWorldController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\FinancialsController;
use App\Http\Controllers\Api\FinancialsExtraController;
use App\Http\Controllers\Api\LearnContentController;
use App\Http\Controllers\Api\LearnController;
use App\Http\Controllers\Api\LessonPreviewController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\NewsletterController;
use App\Http\Controllers\Api\OfferController;
use App\Http\Controllers\Api\OfferLinkController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PlaybackController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\ProvinceController;
use App\Http\Controllers\Api\ProvinceDirectoryController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SmallTemplateController;
use App\Http\Controllers\Api\SolarCalculatorController;
use App\Http\Controllers\Api\WebhookController;
use App\Models\Offer;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink']);
    Route::post('/reset-password', [PasswordResetController::class, 'reset']);
});

// Public catalog
Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses/{course:slug}', [CourseController::class, 'show']);

// Approved reviews + rating summary (public; writing requires an enrolment)
Route::get('/courses/{course:slug}/reviews', [ReviewController::class, 'index']);

// Playback: free-preview lessons are playable by guests; everything else
// requires an enrolled (or admin) authenticated user — enforced in-controller.
Route::get('/lessons/{lesson}/playback', [PlaybackController::class, 'show'])->middleware('content');
// The written sample of the same free-preview lessons, read on the sales page.
Route::get('/lessons/{lesson}/preview', [LessonPreviewController::class, 'show']);

// Payment provider webhooks (server-to-server, signature-verified in-controller)
Route::post('/webhooks/stripe', [WebhookController::class, 'stripe']);

// Reference data: the 52 provinces, for partner filters and the admin editor.
Route::get('/provinces', [ProvinceController::class, 'index'])->middleware('throttle:60,1');

// Public identity and contact details (footer, FAQ, payment pages). Only what
// the admin has filled, and never the fiscal-only fields.
Route::get('/business', [BusinessController::class, 'show'])->middleware('throttle:60,1');

// The two links of an offer e-mail: signed, they need no session. Opening
// one changes nothing (a mail gateway opens every link of an e-mail): the
// offer's page counts the click from its browser, the unsubscribe page's
// button opts out, as does a mail client's one-click POST (RFC 8058).
Route::get('/offers/open/{moment}', [OfferLinkController::class, 'open'])
    ->name('offers.open')->middleware(['signed', 'throttle:30,1']);
Route::post('/offers/open/{moment}', [OfferLinkController::class, 'click'])
    ->middleware(['signed', 'throttle:30,1']);
Route::get('/offers/click.js', [OfferLinkController::class, 'clickScript']);
Route::get('/offers/unsubscribe/{user}', [OfferLinkController::class, 'confirmUnsubscribe'])
    ->name('offers.unsubscribe')->middleware(['signed', 'throttle:30,1']);
Route::post('/offers/unsubscribe/{user}', [OfferLinkController::class, 'unsubscribe'])
    ->middleware(['signed', 'throttle:30,1']);

// Live pricing quote (guest-friendly; owned modules excluded when authenticated)
// The newsletter: sign-up (double opt-in), confirmation and unsubscription by token.
Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1');
Route::post('/newsletter/confirm', [NewsletterController::class, 'confirm'])->middleware('throttle:20,1');
Route::post('/newsletter/unsubscribe', [NewsletterController::class, 'unsubscribe'])->middleware('throttle:20,1');

// The news (Noticias): published pieces, and their pictures.
Route::get('/news', [NewsController::class, 'index'])->middleware('throttle:60,1');
Route::get('/news/{slug}', [NewsController::class, 'show'])->middleware('throttle:60,1');
Route::get('/news/{slug}/image', [NewsController::class, 'image'])->middleware('throttle:120,1');

// The public sample of Plantilla 1 (Compra del solar): the calculator's page.
Route::get('/public/solar-calculator', [SolarCalculatorController::class, 'show'])->middleware('throttle:60,1');
Route::post('/public/solar-calculator', [SolarCalculatorController::class, 'calculate'])->middleware('throttle:30,1');

// Nicolás, the course's AI assistant: whether it has opened (the menu's «Pronto»)
Route::get('/public/assistant', [AssistantController::class, 'public'])->middleware('throttle:60,1');

Route::post('/checkout/quote', [CheckoutController::class, 'quote']);
Route::get('/checkout/methods', [CheckoutController::class, 'methods'])->middleware('throttle:60,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/me', [AuthController::class, 'updateMe']);

    // The account page: e-mail and password behind the current password (and a
    // tight throttle, so it cannot be used to guess it), the devices signed in,
    // a copy of the student's own data.
    Route::put('/me/email', [AccountController::class, 'updateEmail'])->middleware('throttle:6,1');
    Route::put('/me/password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1');
    Route::get('/me/sessions', [AccountController::class, 'sessions']);
    Route::delete('/me/sessions', [AccountController::class, 'closeOtherSessions']);
    Route::delete('/me/sessions/{session}', [AccountController::class, 'closeSession'])->where('session', '[0-9a-f]{24}');
    Route::get('/me/export', [AccountController::class, 'export'])->middleware('throttle:6,1');
    Route::get('/enrollments', [EnrollmentController::class, 'index']);

    // The offers whose moment has come (after the purchase, the milestone, the end).
    Route::get('/me/offers', [OfferController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/me/offers/{stage}/{action}', [OfferController::class, 'record'])
        ->whereIn('stage', Offer::STAGES)->whereIn('action', ['seen', 'click', 'dismiss'])->middleware('throttle:60,1');

    // Course player (enrolled students / admins): the outline, then each
    // page's texts on their own, metered ('content': MeterCourseContent).
    Route::get('/courses/{course:slug}/learn', [LearnController::class, 'show']);
    Route::get('/courses/{course:slug}/lessons/{lesson}/content', [LearnContentController::class, 'lesson'])
        ->whereNumber('lesson')->middleware('content');
    Route::get('/courses/{course:slug}/modules/{module}/content', [LearnContentController::class, 'module'])
        ->whereNumber('module')->middleware('content');

    // Per-module action checklists + the student's own tasks
    Route::get('/courses/{course:slug}/checklists', [ChecklistController::class, 'index'])->middleware('content');
    // The 3D world: what stands after each module (geometry), a module's script and its tracks' (behind its gate, metered)
    Route::get('/courses/{course:slug}/world', [CourseWorldController::class, 'overview']);
    Route::get('/courses/{course:slug}/modules/{module}/world', [CourseWorldController::class, 'module'])->whereNumber('module')->middleware('content');
    Route::get('/courses/{course:slug}/modules/{module}/world/{track}', [CourseWorldController::class, 'track'])
        ->whereNumber('module')->where('track', '[a-z_]+')->middleware('content');
    Route::put('/checklist-items/{item}', [ChecklistController::class, 'toggle'])->whereNumber('item');
    Route::post('/modules/{module}/tasks', [ChecklistController::class, 'storeTask'])->whereNumber('module');
    Route::patch('/tasks/{task}', [ChecklistController::class, 'updateTask'])->whereNumber('task');
    Route::delete('/tasks/{task}', [ChecklistController::class, 'destroyTask'])->whereNumber('task');
    Route::post('/lessons/{lesson}/progress', [ProgressController::class, 'heartbeat']);
    Route::post('/lessons/{lesson}/complete', [ProgressController::class, 'complete']);
    Route::get('/lessons/{lesson}/attachments/{index}', [AttachmentController::class, 'download'])
        ->whereNumber('index')->middleware('content');
    // Printable safety sheet — same access gate as the lesson.

    // Course documents (introduction, resources, annexes) and package downloads
    Route::get('/courses/{course:slug}/documents/{slug}', [CourseDocumentController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')->middleware('content');
    Route::get('/courses/{course:slug}/files/{key}', [CourseFileController::class, 'download'])
        ->where('key', '[a-z0-9-]+')->middleware(['throttle:30,1', 'content']);

    // Anexo A: the student's province, phase by phase
    Route::get('/courses/{course:slug}/directory/{province}', [ProvinceDirectoryController::class, 'show'])
        ->whereNumber('province')->middleware('content');
    // The company directory: a module's companies, and the Partners page.
    Route::get('/courses/{course:slug}/modules/{module}/companies', [CompanyDirectoryController::class, 'module'])
        ->middleware('throttle:120,1');
    Route::get('/courses/{course:slug}/lessons/{lesson}/companies', [CompanyDirectoryController::class, 'lesson'])
        ->whereNumber('lesson')->middleware('throttle:120,1');
    Route::get('/courses/{course:slug}/companies', [CompanyDirectoryController::class, 'index'])
        ->middleware('throttle:120,1');

    // Module quizzes and the final exam (graded on the server)
    Route::get('/quizzes/{quiz}', [QuizController::class, 'show'])->whereNumber('quiz')->middleware('content');
    Route::post('/quizzes/{quiz}/attempts', [QuizController::class, 'start'])
        ->whereNumber('quiz')->middleware(['throttle:30,1', 'content']);
    Route::post('/quiz-attempts/{attempt}/submit', [QuizController::class, 'submit'])
        ->whereNumber('attempt')->middleware('throttle:30,1');

    // Financials: the professional template (the extra), calculated on the server
    Route::get('/courses/{course:slug}/extra', [FinancialsExtraController::class, 'show']);
    Route::prefix('/courses/{course:slug}/financials')->group(function () {
        Route::get('/inputs', [FinancialsController::class, 'inputs'])->middleware('content');
        Route::post('/calculate', [FinancialsController::class, 'calculate'])->middleware('throttle:20,1');
        Route::post('/excel', [FinancialsController::class, 'excel'])->middleware(['throttle:20,1', 'content']);
        Route::get('/scenarios', [FinancialsController::class, 'scenarios']);
        Route::post('/scenarios', [FinancialsController::class, 'storeScenario'])->middleware('throttle:30,1');
        Route::put('/scenarios/{scenario}', [FinancialsController::class, 'updateScenario'])->whereNumber('scenario');
        Route::delete('/scenarios/{scenario}', [FinancialsController::class, 'destroyScenario'])->whereNumber('scenario');
    });

    // The templates with a calculator, each in its module: the five small ones
    // by number, the professional's «números gordos» (Module 1) by its id
    Route::prefix('/courses/{course:slug}/templates')->group(function () {
        Route::get('/', [SmallTemplateController::class, 'index']);
        Route::get('/{key}', [SmallTemplateController::class, 'show'])->where('key', '[1-9]|[a-z][a-z_]{0,40}')->middleware('content');
        Route::post('/{key}/calculate', [SmallTemplateController::class, 'calculate'])->where('key', '[1-9]|[a-z][a-z_]{0,40}')->middleware('throttle:60,1');
        Route::post('/{key}/excel', [SmallTemplateController::class, 'excel'])->where('key', '[1-9]|[a-z][a-z_]{0,40}')->middleware(['throttle:20,1', 'content']);
    });

    // Checkout + orders
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout');
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice'])->whereNumber('order');
    Route::post('/orders/{order}/receipt', [OrderController::class, 'uploadReceipt']);

    // Leave / update your own review (enrolled students only)
    Route::post('/courses/{course:slug}/reviews', [ReviewController::class, 'store']);

    // Nicolás: the student's own conversations, a question (metered like the course material it quotes)
    Route::prefix('/assistant')->group(function () {
        Route::get('/', [AssistantController::class, 'status']);
        Route::get('/conversations', [AssistantController::class, 'conversations']);
        Route::get('/conversations/{conversation}', [AssistantController::class, 'show'])->whereNumber('conversation')->middleware('content');
        Route::delete('/conversations/{conversation}', [AssistantController::class, 'destroy'])->whereNumber('conversation');
        Route::post('/messages', [AssistantController::class, 'ask'])->middleware(['throttle:assistant', 'content']);
    });
});

Route::prefix('admin')->middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::apiResource('courses', AdminCourseController::class);

    Route::post('courses/{course}/modules', [AdminModuleController::class, 'store']);
    Route::put('courses/{course}/modules/reorder', [AdminModuleController::class, 'reorder']);
    Route::put('modules/{module}', [AdminModuleController::class, 'update']);
    Route::delete('modules/{module}', [AdminModuleController::class, 'destroy']);

    Route::post('modules/{module}/lessons', [AdminLessonController::class, 'store']);
    Route::put('modules/{module}/lessons/reorder', [AdminLessonController::class, 'reorder']);
    Route::put('lessons/{lesson}', [AdminLessonController::class, 'update']);
    Route::delete('lessons/{lesson}', [AdminLessonController::class, 'destroy']);

    Route::apiResource('coupons', AdminCouponController::class)->except(['show']);
    Route::apiResource('campaigns', AdminCampaignController::class)->except(['show']);
    Route::apiResource('partners', AdminPartnerController::class)->except(['show']);
    Route::put('modules/{module}/partners', [AdminPartnerController::class, 'syncModule']);
    Route::get('companies', [AdminCompanyController::class, 'index']);
    Route::patch('companies/{company}', [AdminCompanyController::class, 'update']);
    Route::post('companies/visibility', [AdminCompanyController::class, 'bulk']);
    Route::get('offers', [AdminOfferController::class, 'index']);
    Route::put('offers/{offer}', [AdminOfferController::class, 'update'])->whereNumber('offer');
    // The templates: the extra on sale or not, and the legal parameters
    Route::get('templates', [AdminTemplateSettingsController::class, 'show']);
    Route::put('templates/extra', [AdminTemplateSettingsController::class, 'updateExtra']);
    Route::put('templates/legal', [AdminTemplateSettingsController::class, 'updateLegal']);
    Route::put('templates/reference', [AdminTemplateSettingsController::class, 'updateReference']);

    // Order review
    Route::get('orders', [AdminOrderController::class, 'index']);
    Route::get('orders/export', [AdminOrderController::class, 'export']);
    Route::get('orders/{order}', [AdminOrderController::class, 'show'])->whereNumber('order');
    Route::get('orders/{order}/receipt', [AdminOrderController::class, 'receipt'])->whereNumber('order');
    Route::post('orders/{order}/approve', [AdminOrderController::class, 'approve'])->whereNumber('order');
    Route::post('orders/{order}/reject', [AdminOrderController::class, 'reject'])->whereNumber('order');
    Route::post('orders/{order}/grant', [AdminOrderController::class, 'grant'])->whereNumber('order');
    Route::post('orders/{order}/refund', [AdminOrderController::class, 'refund'])->whereNumber('order');

    // Invoicing: seller settings + issued invoices (factura on demand)
    Route::get('invoicing/settings', [AdminInvoicingSettingsController::class, 'show']);
    Route::put('invoicing/settings', [AdminInvoicingSettingsController::class, 'update']);
    Route::get('news', [AdminNewsController::class, 'index']);
    Route::post('news', [AdminNewsController::class, 'store']);
    Route::put('news/{post}', [AdminNewsController::class, 'update'])->whereNumber('post');
    Route::delete('news/{post}', [AdminNewsController::class, 'destroy'])->whereNumber('post');
    Route::post('news/{post}/image', [AdminNewsController::class, 'uploadImage'])->whereNumber('post');
    Route::delete('news/{post}/image', [AdminNewsController::class, 'deleteImage'])->whereNumber('post');
    Route::get('news/{post}/image', [AdminNewsController::class, 'image'])->whereNumber('post');
    Route::get('newsletter', [AdminNewsletterController::class, 'index']);
    Route::get('newsletter/export', [AdminNewsletterController::class, 'export']);
    Route::get('invoices', [AdminInvoiceController::class, 'index']);
    Route::post('orders/{order}/invoice', [AdminInvoiceController::class, 'store'])->whereNumber('order');
    Route::put('invoices/{invoice}', [AdminInvoiceController::class, 'update'])->whereNumber('invoice');
    Route::get('invoices/{invoice}/pdf', [AdminInvoiceController::class, 'pdf'])->whereNumber('invoice');
    Route::post('invoices/{invoice}/send', [AdminInvoiceController::class, 'send'])
        ->whereNumber('invoice')
        ->middleware('throttle:10,1');

    // Review moderation (admins approve/reject what students wrote — never author it)
    Route::get('reviews', [AdminReviewController::class, 'index']);
    Route::post('reviews/{review}/moderate', [AdminReviewController::class, 'moderate'])->whereNumber('review');
    Route::delete('reviews/{review}', [AdminReviewController::class, 'destroy'])->whereNumber('review');

    // Nicolás: readiness, costs, traces, credits
    Route::get('assistant', [AdminAssistantController::class, 'show']);
    Route::get('assistant/traces', [AdminAssistantController::class, 'traces']);
    Route::post('assistant/credits', [AdminAssistantController::class, 'grant'])->middleware('throttle:30,1');

    // Dashboard + students
    Route::get('stats', [AdminStatsController::class, 'index']);
    Route::get('students', [AdminStudentController::class, 'index']);
    Route::get('students/{user}', [AdminStudentController::class, 'show'])->whereNumber('user');
    Route::post('students/{user}/cash-orders', [AdminCashOrderController::class, 'store'])->whereNumber('user');
});
