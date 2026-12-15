<?php

use App\Http\Controllers\Account\AccountDeletionController;
use App\Http\Controllers\Account\DataExportController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AssignmentImageController;
use App\Http\Controllers\AssignmentInterfaceController;
use App\Http\Controllers\AssignmentWorkController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\ClassroomMembershipController;
use App\Http\Controllers\ClassroomTeacherController;
use App\Http\Controllers\CollectionMoveController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\CoTeacherInvitationController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EducationVerificationController;
use App\Http\Controllers\ExamModeController;
use App\Http\Controllers\ExerciseOpenedController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupDocumentController;
use App\Http\Controllers\GroupMembershipController;
use App\Http\Controllers\GroupTemplateController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LessonMediumController;
use App\Http\Controllers\LiveTrackingController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PrepareAcademicYearController;
use App\Http\Controllers\ServiceStatusController;
use App\Http\Controllers\SponsorController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SubmissionGradeController;
use App\Http\Controllers\Support\KofiWebhookController;
use App\Http\Controllers\Support\SupportController;
use App\Http\Controllers\TeacherRoleController;
use App\Http\Controllers\TeacherVerificationController;
use App\Http\Controllers\TeachingResourceController;
use App\Http\Controllers\TeachingResourceMediumController;
use App\Http\Controllers\WorkspaceCollectionController;
use App\Http\Middleware\RestrictDuringExam;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']))
    ->middleware('throttle:60,1');

// État du service : version minimale et maintenance. Toute une classe peut
// partager une adresse IP, d'où un plafond large.
Route::get('/status', ServiceStatusController::class)
    ->middleware('throttle:300,1');

// Formulaire de contact du site meriz.fr : sans compte, lu dans l'admin.
Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:contact');

// Annonce sponsorisée du moment, lue par meriz.fr et l'appli sans compte.
// Toute une classe peut partager une adresse IP, d'où un plafond large.
Route::middleware('throttle:sponsor')->group(function () {
    Route::get('/sponsor', [SponsorController::class, 'show']);
    Route::get('/sponsor/{sponsor}/image', [SponsorController::class, 'image']);
    Route::get('/sponsor/{sponsor}/go', [SponsorController::class, 'go']);
});

// Paiements de la page Ko-fi : appelé par Ko-fi, authentifié par son jeton.
Route::post('/kofi/webhook', KofiWebhookController::class)
    ->middleware('throttle:kofi-webhook');

// Compteur anonyme des exercices ouverts, envoyé par l'application.
Route::post('/stats/exercise-opened', ExerciseOpenedController::class)
    ->middleware('throttle:exercise-opened');

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware(['auth:sanctum', 'throttle:api']);

    // Mot de passe oublié. Publiques par nécessité : on n'a pas de jeton
    // quand on a perdu son mot de passe. La réponse de /forgot ne dit jamais
    // si l'adresse existe.
    Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])
        ->middleware('throttle:password-forgot');

    Route::post('/password/reset', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset');

    // Lien ouvert depuis une boîte mail : pas de jeton, c'est la signature
    // qui authentifie. Répond par une redirection vers l'application.
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:30,1')
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['auth:sanctum', 'throttle:verify-email']);
});

// throttle:api est le plafond général. Chaque route sensible garde en plus sa
// propre limite, bien plus basse.
// RestrictDuringExam : pendant un examen, l'élève n'atteint que l'épreuve.
Route::middleware(['auth:sanctum', 'throttle:api', RestrictDuringExam::class])->group(function () {
    Route::get('/collections', [WorkspaceCollectionController::class, 'index']);
    Route::get('/teaching-resources', [TeachingResourceController::class, 'index']);
    Route::get('/teaching-resources/{teachingResource}/media/{asset}', [TeachingResourceMediumController::class, 'show']);
    Route::post('/teaching-resources', [TeachingResourceController::class, 'store'])->middleware('throttle:library-capture');
    Route::post('/teaching-resources/{teachingResource}/refresh', [TeachingResourceController::class, 'refresh'])->middleware('throttle:library-capture');
    Route::post('/teaching-resources/{teachingResource}/distribution', [TeachingResourceController::class, 'distribute'])->middleware('throttle:library-distribution');
    Route::delete('/teaching-resources/{teachingResource}', [TeachingResourceController::class, 'destroy'])->middleware('throttle:library-capture');
    Route::post('/collections', [WorkspaceCollectionController::class, 'store'])->middleware('throttle:collection-mutation');
    Route::post('/collections/move', [CollectionMoveController::class, 'store'])->middleware('throttle:collection-mutation');
    Route::patch('/collections/{workspaceCollection}', [WorkspaceCollectionController::class, 'update'])->middleware('throttle:collection-mutation');
    Route::patch('/collections/{workspaceCollection}/settings', [WorkspaceCollectionController::class, 'settings'])->middleware('throttle:collection-mutation');
    Route::delete('/collections/{workspaceCollection}', [WorkspaceCollectionController::class, 'destroy'])->middleware('throttle:collection-mutation');
    Route::post('/collections/{workspaceCollection}/academic-year', [PrepareAcademicYearController::class, 'store'])->middleware('throttle:academic-year');
    Route::prefix('me')->group(function () {
        Route::get('/', [MeController::class, 'show']);
        Route::get('/exam', [ExamModeController::class, 'mine']);
        Route::patch('/', [MeController::class, 'update'])->middleware('throttle:60,1');
        Route::patch('/support', [SupportController::class, 'update'])->middleware('throttle:30,1');
        Route::post('/teacher-role', [TeacherRoleController::class, 'store'])->middleware('throttle:6,1');
        Route::get('/teacher-verification', [TeacherVerificationController::class, 'show']);
        Route::post('/teacher-verification', [TeacherVerificationController::class, 'store'])->middleware('throttle:6,60');
        Route::get('/education', [EducationVerificationController::class, 'show']);
        Route::post('/education/invitations', [EducationVerificationController::class, 'invite'])->middleware('throttle:education-invitation');
        Route::post('/education/accept-invitation', [EducationVerificationController::class, 'accept'])->middleware('throttle:education-accept');

        // Emporter ses données, puis fermer son compte. Les deux ne
        // regardent que le compte du jeton.
        Route::get('/export', [DataExportController::class, 'show'])
            ->middleware('throttle:export-data');
        Route::delete('/', [AccountDeletionController::class, 'destroy'])
            ->middleware('throttle:5,60');
    });

    // join est déclarée avant {classroom} pour ne pas être prise pour un id.
    Route::post('/classrooms/join', [ClassroomMembershipController::class, 'join'])
        ->middleware('throttle:join-classroom');

    Route::get('/classrooms', [ClassroomController::class, 'index']);
    Route::get('/me/classroom-invitations', [CoTeacherInvitationController::class, 'index']);
    Route::post('/classrooms/{classroom}/teachers', [ClassroomTeacherController::class, 'store'])
        ->middleware('throttle:co-teacher-invitation');
    Route::get('/classrooms/{classroom}', [ClassroomController::class, 'show']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/classrooms', [ClassroomController::class, 'store']);
        Route::patch('/classrooms/{classroom}', [ClassroomController::class, 'update']);
        Route::delete('/classrooms/{classroom}', [ClassroomController::class, 'destroy']);
        Route::post('/classrooms/{classroom}/code', [ClassroomController::class, 'regenerateCode']);
        Route::delete('/classrooms/{classroom}/members/{member}', [ClassroomMembershipController::class, 'remove']);
        Route::delete('/classrooms/{classroom}/membership', [ClassroomMembershipController::class, 'leave']);
        Route::patch('/classrooms/{classroom}/teachers/{seat}', [ClassroomTeacherController::class, 'update']);
        Route::delete('/classrooms/{classroom}/teachers/{seat}', [ClassroomTeacherController::class, 'destroy']);
        Route::post('/classroom-invitations/{invitation}/accept', [CoTeacherInvitationController::class, 'accept']);
        Route::delete('/classroom-invitations/{invitation}', [CoTeacherInvitationController::class, 'decline']);
    });

    // Devoirs
    Route::get('/classrooms/{classroom}/assignments', [AssignmentController::class, 'indexForClassroom']);
    Route::get('/assignments', [AssignmentController::class, 'index']);
    Route::get('/assignments/{assignment}', [AssignmentController::class, 'show']);
    Route::get('/assignments/{assignment}/interface-settings', [AssignmentInterfaceController::class, 'show']);
    Route::get('/assignments/{assignment}/image', [AssignmentImageController::class, 'show']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/classrooms/{classroom}/assignments', [AssignmentController::class, 'store']);
        Route::patch('/assignments/{assignment}', [AssignmentController::class, 'update']);
        Route::delete('/assignments/{assignment}', [AssignmentController::class, 'destroy']);
        Route::post('/assignments/{assignment}/publication', [AssignmentController::class, 'publish']);
        Route::delete('/assignments/{assignment}/publication', [AssignmentController::class, 'unpublish']);
        Route::post('/assignments/{assignment}/solution-release', [AssignmentController::class, 'releaseSolution']);
        Route::delete('/assignments/{assignment}/solution-release', [AssignmentController::class, 'withholdSolution']);
        Route::delete('/assignments/{assignment}/image', [AssignmentImageController::class, 'destroy']);
    });

    // Vues d'ensemble, lecture seule
    Route::get('/overview/to-grade', [OverviewController::class, 'toGrade']);
    Route::get('/overview/my-assignments', [OverviewController::class, 'myAssignments']);

    // Cours
    Route::get('/classrooms/{classroom}/lessons', [LessonController::class, 'indexForClassroom']);
    Route::get('/lessons', [LessonController::class, 'index']);
    Route::get('/lessons/{lesson}', [LessonController::class, 'show']);
    Route::get('/lessons/{lesson}/media/{medium}', [LessonMediumController::class, 'show']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/classrooms/{classroom}/lessons', [LessonController::class, 'store']);
        Route::patch('/lessons/{lesson}', [LessonController::class, 'update']);
        Route::delete('/lessons/{lesson}', [LessonController::class, 'destroy']);
        Route::post('/lessons/{lesson}/publication', [LessonController::class, 'publish']);
        Route::delete('/lessons/{lesson}/publication', [LessonController::class, 'unpublish']);
        Route::delete('/lessons/{lesson}/media/{medium}', [LessonMediumController::class, 'destroy']);
    });

    Route::post('/lessons/{lesson}/media', [LessonMediumController::class, 'store'])
        ->middleware('throttle:20,1');

    // Rendus
    Route::get('/assignments/{assignment}/submission', [SubmissionController::class, 'mine']);
    Route::get('/assignments/{assignment}/submissions', [SubmissionController::class, 'index']);
    Route::get('/submissions/{submission}', [SubmissionController::class, 'show']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::put('/assignments/{assignment}/submission', [SubmissionController::class, 'store']);
        Route::post('/submissions/{submission}/grade', [SubmissionGradeController::class, 'store']);
        Route::delete('/submissions/{submission}/grade', [SubmissionGradeController::class, 'destroy']);
    });

    // Suivi en direct : lecture seule, hormis le drapeau.
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('/assignments/{assignment}/live', [LiveTrackingController::class, 'index']);
        Route::get('/assignments/{assignment}/live/{student}', [LiveTrackingController::class, 'show']);
        // Ping d'observation : n'écrit que la trace de lecture.
        Route::post('/assignments/{assignment}/live/{student}/seen', [LiveTrackingController::class, 'seen']);
    });

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/assignments/{assignment}/live-tracking', [LiveTrackingController::class, 'enable']);
        Route::delete('/assignments/{assignment}/live-tracking', [LiveTrackingController::class, 'disable']);
    });

    // Mode examen : le prof le pose et lit la trace, l'élève signale.
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/assignments/{assignment}/exam-mode', [ExamModeController::class, 'start']);
        Route::delete('/assignments/{assignment}/exam-mode', [ExamModeController::class, 'stop']);
    });
    Route::get('/assignments/{assignment}/exam-events', [ExamModeController::class, 'events'])
        ->middleware('throttle:120,1');
    Route::post('/assignments/{assignment}/exam-events', [ExamModeController::class, 'report'])
        ->middleware('throttle:exam-events');

    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/assignments/{assignment}/image', [AssignmentImageController::class, 'store']);
        // Commencer un devoir : crée le travail rattaché, avec base ou non.
        Route::post('/assignments/{assignment}/start', [AssignmentWorkController::class, 'start']);
        // Ancien nom, conservé le temps que l'application passe à /start.
        Route::post('/assignments/{assignment}/copy', [AssignmentWorkController::class, 'start']);
    });

    // Groupes d'élèves
    Route::post('/groups/join', [GroupMembershipController::class, 'join'])
        ->middleware('throttle:join-group');

    Route::get('/groups', [GroupController::class, 'index']);
    Route::get('/groups/{group}', [GroupController::class, 'show']);
    Route::get('/groups/{group}/documents', [GroupDocumentController::class, 'index']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/groups', [GroupController::class, 'store']);
        Route::patch('/groups/{group}', [GroupController::class, 'update']);
        Route::delete('/groups/{group}', [GroupController::class, 'destroy']);
        Route::post('/groups/{group}/code', [GroupController::class, 'regenerateCode']);
        Route::delete('/groups/{group}/members/{participant}', [GroupMembershipController::class, 'remove']);
        Route::delete('/groups/{group}/membership', [GroupMembershipController::class, 'leave']);
        Route::post('/groups/{group}/documents', [GroupDocumentController::class, 'store'])
            ->middleware('throttle:create-document');
    });

    // Commentaires d'un travail : généraux, ou posés sur le schéma.
    Route::get('/documents/{document}/comments', [CommentController::class, 'index']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/documents/{document}/comments', [CommentController::class, 'store']);
        Route::post('/comments/{comment}/resolution', [CommentController::class, 'resolve']);
        Route::delete('/comments/{comment}/resolution', [CommentController::class, 'reopen']);
        Route::patch('/comments/{comment}/position', [CommentController::class, 'move']);
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);
    });

    Route::apiResource('documents', DocumentController::class)->only(['index', 'show']);
    Route::post('/documents', [DocumentController::class, 'store'])->middleware('throttle:create-document');
    Route::post('/documents/{document}/group-distribution', [GroupTemplateController::class, 'store'])->middleware('throttle:group-template-distribution');
    Route::apiResource('documents', DocumentController::class)->only(['update', 'destroy'])
        ->middleware('throttle:60,1');
});
