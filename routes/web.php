<?php

use App\Http\Controllers\ApplicationActivitiesController;
use App\Http\Controllers\ApplicationLinksController;
use App\Http\Controllers\ApplicationsController;
use App\Http\Controllers\CheckpointConfigurationController;
use App\Http\Controllers\RolePrivilegesController;
use App\Http\Controllers\ApplicationTypeConfigurationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\CounsellorIntakeFormController;
use App\Http\Controllers\CountryConfigurationController;
use App\Http\Controllers\EventConfigurationController;
use App\Http\Controllers\EventReferralConfigurationController;
use App\Http\Controllers\EventRegistrationFormController;
use App\Http\Controllers\HolidaysController;
use App\Http\Controllers\LeadsController;
use App\Http\Controllers\MigrationAgentConfigurationController;
use App\Http\Controllers\MyOfficesController;
use App\Http\Controllers\NominationSubclassConfigurationController;
use App\Http\Controllers\OrganisationApplicationsController;
use App\Http\Controllers\OrganisationsController;
use App\Http\Controllers\OrganisationTasksController;
use App\Http\Controllers\RecordNotesController;
use App\Http\Controllers\RecordEmailController;
use App\Http\Controllers\RfisController;
use App\Http\Controllers\TasksController;
use App\Http\Controllers\StudyIntakeController;
use App\Http\Controllers\UserConfigurationController;
use App\Http\Controllers\UserInvitationController;
use App\Http\Controllers\WebsiteLeadFormController;
use Illuminate\Support\Facades\Route;

$registerRoutes = function () {
    Route::get('/study-intake/{key}', [StudyIntakeController::class, 'show'])
        ->middleware(['signed', 'throttle:30,1'])->name('study-intake.show');
    Route::post('/study-intake/{key}', [StudyIntakeController::class, 'submit'])
        ->middleware(['signed', 'throttle:10,1'])->name('study-intake.submit');
    Route::get('/invitation/{token}', [UserInvitationController::class, 'show'])->name('invitation.accept');
    Route::post('/invitation', [UserInvitationController::class, 'accept'])->middleware('throttle:6,1')->name('invitation.store');
    Route::get('/contact', [WebsiteLeadFormController::class, 'contact'])->name('website.contact');
    Route::post('/contact', [WebsiteLeadFormController::class, 'submitContact'])->name('website.contact.submit');
    Route::get('/book-a-free-consultation', [WebsiteLeadFormController::class, 'consultation'])->name('website.consultation');
    Route::post('/book-a-free-consultation', [WebsiteLeadFormController::class, 'submitConsultation'])->name('website.consultation.submit');
    Route::get('/website/captcha/image', [WebsiteLeadFormController::class, 'captchaImage'])->name('website.captcha.image');
    Route::get('/website/captcha/refresh', [WebsiteLeadFormController::class, 'refreshCaptcha'])->name('website.captcha.refresh');
    Route::get('/intake/{counsellor}', [CounsellorIntakeFormController::class, 'show'])->name('counsellor-intake.show');
    Route::post('/intake/{counsellor}', [CounsellorIntakeFormController::class, 'submit'])->name('counsellor-intake.submit');
    Route::get('/intake/{counsellor}/thanks', [CounsellorIntakeFormController::class, 'thanks'])->name('counsellor-intake.thanks');
    Route::get('/events/{event}/register', [EventRegistrationFormController::class, 'show'])->name('event-registration.show');
    Route::post('/events/{event}/register', [EventRegistrationFormController::class, 'submit'])->name('event-registration.submit');
    Route::get('/events/{event}/register/thanks', [EventRegistrationFormController::class, 'thanks'])->name('event-registration.thanks');

    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'create'])->name('login');
        Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:crm-login')->name('login.store');
        Route::get('/login/verify', [AuthController::class, 'challenge'])->name('login.mfa');
        Route::post('/login/verify', [AuthController::class, 'verify'])->middleware('throttle:crm-mfa')->name('login.mfa.verify');
    });

    Route::post('/logout', [AuthController::class, 'destroy'])
        ->middleware('auth')
        ->name('logout');

    Route::middleware(['auth', 'active-user'])->group(function () {
        Route::get('/account/security', [AuthController::class, 'security'])->name('account.security');
        Route::post('/account/security', [AuthController::class, 'enroll'])->middleware('throttle:crm-mfa-enrollment')->name('account.security.enroll');
    });

    Route::middleware(['auth', 'active-user', 'crm-privilege'])->group(function () {
        foreach (['clients', 'organisations', 'applications'] as $emailModule) {
            Route::get('/'.$emailModule.'/{recordId}/email', [RecordEmailController::class, 'show'])
                ->whereNumber('recordId')->name($emailModule.'.email');
            Route::post('/'.$emailModule.'/{recordId}/email', [RecordEmailController::class, 'submit'])
                ->whereNumber('recordId')->middleware('throttle:20,1')->name($emailModule.'.email.submit');
        }
        Route::get('/walk-in-forms', [CounsellorIntakeFormController::class, 'index'])->name('counsellor-intake.index');
        Route::post('/{module}/{recordId}/notes', [RecordNotesController::class, 'save'])
            ->whereIn('module', ['clients', 'leads', 'applications'])->whereNumber('recordId')->name('notes.store');
        Route::match(['patch', 'delete'], '/{module}/{recordId}/notes/{noteId}', [RecordNotesController::class, 'save'])
            ->whereIn('module', ['clients', 'leads', 'applications'])->whereNumber('recordId')->name('notes.update');
        Route::get('/', function () {
            return view('crm.home');
        })->name('home');

        foreach ([
            'reports' => 'Reports',
        ] as $route => $heading) {
            Route::get('/'.$route, fn () => view('crm.section', [
                'title' => 'PSC CRM - '.$heading,
                'activeLabel' => $heading,
                'heading' => $heading,
            ]))->name($route);
        }

        Route::get('/tasks', [TasksController::class, 'index'])->name('tasks');
        Route::post('/tasks', [TasksController::class, 'store'])->name('tasks.store');
        Route::get('/tasks/export', [TasksController::class, 'export'])->name('tasks.export');

        Route::get('/rfis', [RfisController::class, 'index'])->name('rfis');
        Route::get('/rfis/export', [RfisController::class, 'export'])->name('rfis.export');
        Route::get('/rfis/{rfi}/edit', [RfisController::class, 'edit'])->whereNumber('rfi')->name('rfis.edit');
        Route::patch('/rfis/{rfi}', [RfisController::class, 'update'])->whereNumber('rfi')->name('rfis.update');
        Route::patch('/rfis/{rfi}/notes', [RfisController::class, 'notes'])->whereNumber('rfi')->name('rfis.notes');
        Route::delete('/rfis/{rfi}', [RfisController::class, 'destroy'])->whereNumber('rfi')->name('rfis.destroy');
        Route::get('/rfis/{rfi}/documents/{document}', [RfisController::class, 'document'])->whereNumber('rfi')->name('rfis.document');
        Route::get('/applications/{application}/rfis/create', [RfisController::class, 'create'])->whereNumber('application')->name('applications.rfis.create');
        Route::post('/applications/{application}/rfis', [RfisController::class, 'store'])->whereNumber('application')->name('applications.rfis.store');

        Route::get('/applications', [ApplicationsController::class, 'index'])->name('applications');
        Route::get('/applications/export', [ApplicationsController::class, 'export'])->name('applications.export');
        Route::get('/applications/{application}/linked-items', [ApplicationLinksController::class, 'edit'])->whereNumber('application')->name('applications.links.edit');
        Route::post('/applications/{application}/linked-items', [ApplicationLinksController::class, 'update'])->whereNumber('application')->name('applications.links.update');
        Route::get('/applications/{application}', [ApplicationsController::class, 'show'])->whereNumber('application')->name('applications.show');
        Route::get('/applications/{application}/service-agreement', [\App\Http\Controllers\ServiceAgreementBuilderController::class, 'show'])
            ->whereNumber('application')->name('applications.agreement.builder.edit');
        Route::post('/applications/{application}/service-agreement', [\App\Http\Controllers\ServiceAgreementBuilderController::class, 'create'])
            ->whereNumber('application')->name('applications.agreement.builder.store');
        Route::patch('/applications/{application}/service-agreement', [\App\Http\Controllers\ServiceAgreementBuilderController::class, 'save'])
            ->whereNumber('application')->name('applications.agreement.builder.update');
        Route::post('/applications/{application}/service-agreement/delivery', [\App\Http\Controllers\ServiceAgreementBuilderController::class, 'manage'])
            ->whereNumber('application')->name('applications.agreement.builder.delivery');
        Route::get('/applications/{application}/service-agreement/{agreement}/files/{file}', [\App\Http\Controllers\ServiceAgreementBuilderController::class, 'download'])
            ->whereNumber(['application', 'agreement'])->whereIn('file', ['signed-agreement', 'completion-certificate'])
            ->name('applications.agreement.builder.download');
        Route::post('/applications/{application}/study-intake', [StudyIntakeController::class, 'send'])
            ->whereNumber('application')->middleware('throttle:5,1')->name('applications.study-intake.send');
        Route::post('/applications/{application}/study-forms', [StudyIntakeController::class, 'prepare'])
            ->whereNumber('application')->middleware('throttle:10,1')->name('applications.study-forms.prepare');
        Route::get('/applications/{application}/study-forms/{intake}', [StudyIntakeController::class, 'view'])
            ->whereNumber(['application', 'intake'])->name('applications.study-forms.view');
        Route::patch('/applications/{application}/study-intake', [StudyIntakeController::class, 'correct'])
            ->whereNumber('application')->name('applications.study-intake.correct');
        Route::patch('/applications/{application}', [ApplicationsController::class, 'update'])->whereNumber('application')->name('applications.update');
        Route::post('/applications/{application}/services', [\App\Http\Controllers\ApplicationServicesController::class, 'save'])->whereNumber('application')->name('applications.services.store');
        Route::patch('/applications/{application}/services/{service}', [\App\Http\Controllers\ApplicationServicesController::class, 'save'])->whereNumber(['application', 'service'])->name('applications.services.update');
        Route::delete('/applications/{application}/services/{service}', [\App\Http\Controllers\ApplicationServicesController::class, 'destroy'])->whereNumber(['application', 'service'])->name('applications.services.destroy');
        Route::get('/applications/{application}/services/{service}/screenshot', [\App\Http\Controllers\ApplicationServicesController::class, 'screenshot'])->whereNumber(['application', 'service'])->name('applications.services.screenshot');
        Route::patch('/applications/{application}/checkpoints', [ApplicationsController::class, 'updateCheckpoints'])->whereNumber('application')->name('applications.checkpoints.update');
        Route::get('/applications/{application}/organisation-details/edit', [OrganisationApplicationsController::class, 'edit'])->whereNumber('application')->name('applications.organisation-details.edit');
        Route::patch('/applications/{application}/organisation-details', [OrganisationApplicationsController::class, 'update'])->whereNumber('application')->name('applications.organisation-details.update');
        Route::post('/applications/{application}/activities', [ApplicationActivitiesController::class, 'store'])->whereNumber('application')->name('applications.activities.store');

        Route::get('/organisations', [OrganisationsController::class, 'index'])->name('organisations');
        Route::get('/organisations/search', [OrganisationsController::class, 'search'])->name('organisations.search');
        Route::get('/organisations/search/{organisation}', [OrganisationsController::class, 'searchShow'])->whereNumber('organisation')->name('organisations.search.show');
        Route::get('/organisations/export', [OrganisationsController::class, 'export'])->name('organisations.export');
        Route::get('/organisations/create', [OrganisationsController::class, 'create'])->name('organisations.create');
        Route::post('/organisations', [OrganisationsController::class, 'store'])->name('organisations.store');
        Route::get('/organisations/{organisation}', [OrganisationsController::class, 'show'])->whereNumber('organisation')->name('organisations.show');
        Route::get('/organisations/{organisation}/edit', [OrganisationsController::class, 'edit'])->whereNumber('organisation')->name('organisations.edit');
        Route::patch('/organisations/{organisation}', [OrganisationsController::class, 'update'])->whereNumber('organisation')->name('organisations.update');
        Route::post('/organisations/{organisation}/contacts', [OrganisationsController::class, 'saveContact'])->whereNumber('organisation')->name('organisations.contacts.store');
        Route::patch('/organisations/{organisation}/contacts/{contact}', [OrganisationsController::class, 'saveContact'])->whereNumber(['organisation', 'contact'])->name('organisations.contacts.update');
        Route::get('/organisations/{organisation}/applications/create', [OrganisationApplicationsController::class, 'create'])->whereNumber('organisation')->name('organisations.applications.create');
        Route::get('/organisations/{organisation}/nominees', [OrganisationApplicationsController::class, 'nominees'])->whereNumber('organisation')->name('organisations.nominees');
        Route::post('/organisations/{organisation}/applications', [OrganisationApplicationsController::class, 'store'])->whereNumber('organisation')->name('organisations.applications.store');
        Route::post('/organisations/{organisation}/tasks', [OrganisationTasksController::class, 'store'])->whereNumber('organisation')->name('organisations.tasks.store');
        Route::patch('/organisations/{organisation}/tasks/{task}', [OrganisationTasksController::class, 'update'])->whereNumber(['organisation', 'task'])->name('organisations.tasks.update');
        Route::delete('/organisations/{organisation}/tasks/{task}', [OrganisationTasksController::class, 'destroy'])->whereNumber(['organisation', 'task'])->name('organisations.tasks.destroy');

        Route::get('/clients', [ClientsController::class, 'index'])->name('clients');
        Route::get('/clients/export', [ClientsController::class, 'export'])->name('clients.export');
        Route::get('/clients/create', [ClientsController::class, 'create'])->name('clients.create');
        Route::post('/clients', [ClientsController::class, 'store'])->name('clients.store');
        Route::get('/clients/search', [ClientsController::class, 'search'])->name('clients.search');
        Route::post('/clients/{clientId}/applications', [ClientsController::class, 'createApplication'])->name('clients.applications.create');
        Route::get('/clients/{clientId}', [ClientsController::class, 'show'])->name('clients.show');
        Route::get('/clients/{clientId}/passport-photo', [ClientsController::class, 'passportPhoto'])->name('clients.passport-photo');
        Route::post('/clients/{clientId}/edit', [ClientsController::class, 'edit'])->name('clients.edit');
        Route::patch('/clients/{clientId}', [ClientsController::class, 'update'])->name('clients.update');
        Route::post('/clients/{clientId}/discard', [ClientsController::class, 'discard'])->name('clients.discard');

        Route::get('/leads', [LeadsController::class, 'index'])->name('leads');
        Route::get('/leads/export', [LeadsController::class, 'export'])->name('leads.export');
        Route::post('/leads/{leadId}/applications', [LeadsController::class, 'createApplication'])->name('leads.applications.create');
        Route::patch('/leads/{leadId}', [LeadsController::class, 'update'])->name('leads.update');
        Route::get('/leads/{leadId}', [LeadsController::class, 'show'])->name('leads.show');
        Route::get('/leads/{leadId}/edit', [LeadsController::class, 'edit'])->name('leads.edit');

        Route::get('/holidays', [HolidaysController::class, 'index'])->name('holidays');
        Route::get('/holidays/create', [HolidaysController::class, 'create'])->name('holidays.create');
        Route::post('/holidays', [HolidaysController::class, 'store'])->name('holidays.store');
        Route::get('/holidays/{holiday}/edit', [HolidaysController::class, 'edit'])->name('holidays.edit');
        Route::patch('/holidays/{holiday}', [HolidaysController::class, 'update'])->name('holidays.update');
        Route::patch('/holidays/{holiday}/cancel', [HolidaysController::class, 'cancel'])->name('holidays.cancel');

        Route::get('/configuration', [ConfigurationController::class, 'index'])->name('configuration');
        Route::get('/configuration/agent-fees', [\App\Http\Controllers\AgentFeeConfigurationController::class, 'show'])->name('configuration.agent-fees');
        Route::patch('/configuration/agent-fees', [\App\Http\Controllers\AgentFeeConfigurationController::class, 'update'])->name('configuration.agent-fees.update');
        Route::get('/configuration/service-agreements', [\App\Http\Controllers\ServiceAgreementConfigurationController::class, 'index'])->name('configuration.service-agreements');
        Route::post('/configuration/service-agreements/templates', [\App\Http\Controllers\ServiceAgreementConfigurationController::class, 'saveTemplate'])->name('configuration.service-agreements.store');
        Route::patch('/configuration/service-agreements/templates/{template}', [\App\Http\Controllers\ServiceAgreementConfigurationController::class, 'saveTemplate'])->whereNumber('template')->name('configuration.service-agreements.update');
        Route::patch('/configuration/service-agreements/settings', [\App\Http\Controllers\ServiceAgreementConfigurationController::class, 'saveSettings'])->name('configuration.service-agreements.settings');
        Route::get('/configuration/service-agreements/guide', [\App\Http\Controllers\ServiceAgreementConfigurationController::class, 'guide'])->name('configuration.service-agreements.guide');
        Route::get('/configuration/privileges', [RolePrivilegesController::class, 'index'])->name('role-privileges');
        Route::patch('/configuration/privileges/{role}', [RolePrivilegesController::class, 'update'])->name('role-privileges.update');
        Route::post('/configuration/migration-agents', [MigrationAgentConfigurationController::class, 'store'])->name('configuration.migration-agents.store');
        Route::patch('/configuration/migration-agents/{migrationAgent}', [MigrationAgentConfigurationController::class, 'update'])->name('configuration.migration-agents.update');
        Route::delete('/configuration/migration-agents/{migrationAgent}', [MigrationAgentConfigurationController::class, 'destroy'])->name('configuration.migration-agents.destroy');
        Route::get('/configuration/migration-agents/{migrationAgent}/signature', [MigrationAgentConfigurationController::class, 'signature'])->name('configuration.migration-agents.signature');
        Route::post('/configuration/nomination-subclasses', [NominationSubclassConfigurationController::class, 'store'])->name('configuration.nomination-subclasses.store');
        Route::patch('/configuration/nomination-subclasses/{nominationSubclass}', [NominationSubclassConfigurationController::class, 'update'])->name('configuration.nomination-subclasses.update');
        Route::delete('/configuration/nomination-subclasses/{nominationSubclass}', [NominationSubclassConfigurationController::class, 'destroy'])->name('configuration.nomination-subclasses.destroy');
        Route::patch('/configuration/application-types', [ApplicationTypeConfigurationController::class, 'update'])->name('configuration.application-types.update');
        Route::post('/configuration/documents', [\App\Http\Controllers\DocumentConfigurationController::class, 'store'])->name('configuration.documents.store');
        Route::patch('/configuration/visa-charges', [\App\Http\Controllers\VisaChargeConfigurationController::class, 'update'])->name('configuration.visa-charges.update');
        Route::post('/configuration/service-costs', [\App\Http\Controllers\ServiceCostConfigurationController::class, 'store'])->name('configuration.service-costs.store');
        Route::patch('/configuration/service-costs/{serviceCost}', [\App\Http\Controllers\ServiceCostConfigurationController::class, 'update'])->name('configuration.service-costs.update');
        Route::delete('/configuration/service-costs/{serviceCost}', [\App\Http\Controllers\ServiceCostConfigurationController::class, 'destroy'])->name('configuration.service-costs.destroy');
        Route::post('/configuration/checkpoints', [CheckpointConfigurationController::class, 'store'])->name('configuration.checkpoints.store');
        Route::patch('/configuration/checkpoints/{checkpoint}', [CheckpointConfigurationController::class, 'update'])->whereNumber('checkpoint')->name('configuration.checkpoints.update');
        Route::delete('/configuration/checkpoints/{checkpoint}', [CheckpointConfigurationController::class, 'destroy'])->whereNumber('checkpoint')->name('configuration.checkpoints.destroy');
        Route::patch('/configuration/workflow-checkpoints', [CheckpointConfigurationController::class, 'assign'])->name('configuration.workflow-checkpoints.update');
        Route::post('/configuration/event-marketing', [EventReferralConfigurationController::class, 'store'])->name('configuration.event-marketing.store');
        Route::patch('/configuration/event-marketing/{eventReferral}', [EventReferralConfigurationController::class, 'update'])->name('configuration.event-marketing.update');
        Route::post('/configuration/events', [EventConfigurationController::class, 'store'])->name('configuration.events.store');
        Route::patch('/configuration/events/{event}', [EventConfigurationController::class, 'update'])->name('configuration.events.update');
        Route::post('/configuration/countries', [CountryConfigurationController::class, 'store'])->name('configuration.countries.store');
        Route::patch('/configuration/countries/{country}', [CountryConfigurationController::class, 'update'])->name('configuration.countries.update');
        Route::delete('/configuration/countries/{country}', [CountryConfigurationController::class, 'destroy'])->name('configuration.countries.destroy');
        Route::post('/configuration/redirections', [ConfigurationController::class, 'storeRedirection'])->name('configuration.redirections.store');
        Route::patch('/configuration/redirections/{redirection}', [ConfigurationController::class, 'updateRedirection'])->name('configuration.redirections.update');
        Route::delete('/configuration/redirections/{redirection}', [ConfigurationController::class, 'destroyRedirection'])->name('configuration.redirections.destroy');
        Route::post('/configuration/users', [UserConfigurationController::class, 'store'])->name('configuration.users.store');
        Route::patch('/configuration/users', [UserConfigurationController::class, 'updateMany'])->name('configuration.users.save');
        Route::patch('/configuration/users/{user}', [UserConfigurationController::class, 'update'])->name('configuration.users.update');
        Route::get('/configuration/users/{user}/picture', [UserConfigurationController::class, 'picture'])->name('configuration.users.picture');
        Route::post('/configuration/regions', [ConfigurationController::class, 'storeRegion'])->name('configuration.regions.store');
        Route::patch('/configuration/regions/{region}', [ConfigurationController::class, 'updateRegion'])->name('configuration.regions.update');
        Route::patch('/configuration/offices', [ConfigurationController::class, 'updateOffices'])->name('configuration.offices.update');
        Route::post('/configuration/locations', [ConfigurationController::class, 'storeLocation'])->name('configuration.locations.store');
        Route::patch('/configuration/locations/{location}', [ConfigurationController::class, 'updateLocation'])->name('configuration.locations.update');
        Route::delete('/configuration/locations/{location}', [ConfigurationController::class, 'destroyLocation'])->name('configuration.locations.destroy');
        Route::post('/configuration/education-levels', [ConfigurationController::class, 'storeEducationLevel'])->name('configuration.education-levels.store');
        Route::patch('/configuration/education-levels/{educationLevel}', [ConfigurationController::class, 'updateEducationLevel'])->name('configuration.education-levels.update');
        Route::delete('/configuration/education-levels/{educationLevel}', [ConfigurationController::class, 'destroyEducationLevel'])->name('configuration.education-levels.destroy');

        Route::prefix('my-offices')->name('my-offices.')->group(function () {
            Route::get('/', [MyOfficesController::class, 'index'])->name('index');
            Route::get('/clients', [MyOfficesController::class, 'clients'])->name('clients');
            Route::get('/applications', [MyOfficesController::class, 'applications'])->name('applications');
            Route::get('/leads', [MyOfficesController::class, 'leads'])->name('leads');
            Route::get('/tasks', [MyOfficesController::class, 'tasks'])->name('tasks');
            Route::get('/rfi', [MyOfficesController::class, 'rfi'])->name('rfi');
        });

        Route::redirect('/study-applications', '/applications')->name('study-applications');
        Route::redirect('/rfi', '/rfis')->name('rfi');
        Route::redirect('/reporting', '/reports')->name('reporting');
        Route::redirect('/services', '/applications')->name('services');

        Route::view('/data-upload', 'payroll.data-upload')->name('data-upload');
        Route::view('/master-categories', 'payroll.master-categories')->name('master-categories');
        Route::view('/summary', 'payroll.summary')->name('summary');
        Route::view('/departmental-summary', 'payroll.departmental-summary')->name('departmental-summary');
        Route::view('/journals-export', 'payroll.journals-export')->name('journals-export');
        Route::view('/project-status', 'payroll.project-status')->name('project-status');
    });
};

$basePath = trim(parse_url(config('app.url'), PHP_URL_PATH) ?? '', '/');

if ($basePath !== '') {
    Route::prefix($basePath)->group($registerRoutes);
} else {
    $registerRoutes();
}
