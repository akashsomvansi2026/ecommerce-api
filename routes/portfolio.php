<?php

declare(strict_types=1);

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Helpers\PortfolioResponse;
use App\Helpers\Response;
use App\Repositories\PortfolioRepository;
use App\Services\PortfolioAuthService;
use App\Services\PortfolioContentService;
use App\Services\OnlineClassService;
use App\Services\RazorpayService;
use App\Services\RegistrationService;
use App\Services\SmtpService;
use App\Services\ResumeImportService;
use App\Services\HrOutreachService;
use App\Services\VocabularyService;
use App\Services\PortfolioSettingsService;
use Config\Database;

$path = strtolower(rtrim($uri, '/'));
$collections = require dirname(__DIR__) . '/config/portfolio-collections.php';
$routes = [
    'GET /api/health' => ['health'],
    'GET /api/realtime' => ['realtime-http'],
    'POST /api/auth/login' => ['login', null, 5],
    'POST /api/auth/register' => ['register', null, 5],
    'POST /api/auth/refresh' => ['refresh'],
    'POST /api/auth/logout' => ['logout'],
    'GET /api/auth/me' => ['me', 'user'],
    'POST /api/auth/change-password' => ['change-password', 'user'],
    'GET /api/profile' => ['profile'],
    'PUT /api/profile' => ['save-profile', 'admin'],
    'POST /api/contact' => ['submit-contact', null, 10],
    'GET /api/contact' => ['contact-messages', 'admin'],
    'PUT /api/contact/{id}/read' => ['mark-contact-read', 'admin'],
    'DELETE /api/contact/{id}' => ['delete-contact', 'admin'],
    'GET /api/dashboard' => ['dashboard', 'admin'],
    'POST /api/chatbot/chat' => ['chatbot-ask', null, 30],
    'POST /api/chatbot/ask' => ['chatbot-ask', null, 30],
    'GET /api/chatbot/questions' => ['chatbot-questions'],
    'GET /api/chatbot/search' => ['chatbot-questions'],
    'GET /api/chatbot/categories' => ['chatbot-categories'],
    'GET /api/chatbot/suggested-questions' => ['chatbot-suggest'],
    'GET /api/chatbot/intents' => ['chatbot-intents'],
    'GET /api/chatbot/conversations/{segment}' => ['chatbot-conversation', null, 30],
    'POST /api/chatbot/feedback' => ['chatbot-feedback', null, 30],
    'POST /api/chatbot/leads' => ['chatbot-lead', null, 30],
    'GET /api/chatbot/admin/knowledge' => ['chatbot-knowledge', 'admin'],
    'POST /api/chatbot/admin/knowledge' => ['chatbot-knowledge-create', 'admin'],
    'PUT /api/chatbot/admin/knowledge/{id}' => ['chatbot-knowledge-update', 'admin'],
    'DELETE /api/chatbot/admin/knowledge/{id}' => ['chatbot-knowledge-delete', 'admin'],
    'POST /api/chatbot/admin/knowledge/auto-train' => ['chatbot-auto-train', 'admin'],
    'POST /api/chatbot/admin/knowledge/bulk-import' => ['chatbot-bulk', 'admin'],
    'GET /api/chatbot/admin/queries' => ['chatbot-queries', 'admin'],
    'POST /api/chatbot/admin/queries/{id}/review' => ['chatbot-review', 'admin'],
    'POST /api/chatbot/admin/intents' => ['chatbot-intent-create', 'admin'],
    'PUT /api/chatbot/admin/intents/{id}' => ['chatbot-intent-update', 'admin'],
    'DELETE /api/chatbot/admin/intents/{id}' => ['chatbot-intent-delete', 'admin'],
    'GET /api/chatbot/admin/conversations' => ['chatbot-conversations', 'admin'],
    'POST /api/hr-outreach/send' => ['outreach-send', 'admin'],
    'GET /api/hr-outreach/logs' => ['outreach-list', 'admin'],
    'GET /api/hr-outreach/logs/{id}' => ['outreach-detail', 'admin'],
    'DELETE /api/hr-outreach/logs/{id}' => ['outreach-delete', 'admin'],
    'GET /api/hr-outreach/stats' => ['outreach-stats', 'admin'],
    'GET /api/hr-outreach/templates' => ['outreach-templates', 'admin'],
    'GET /api/children' => ['family-children', 'user'],
    'GET /api/children/{id}' => ['family-child', 'user'],
    'POST /api/children/pair-code' => ['family-pair-code', 'user'],
    'POST /api/children/pair' => ['family-pair', 'user'],
    'PUT /api/children/{id}/name' => ['family-child-name', 'user'],
    'DELETE /api/children/{id}' => ['family-child-delete', 'user'],
    'PATCH /api/children/{id}/tracking' => ['family-child-toggle', 'user'],
    'GET /api/children/{id}/location' => ['family-child-location', 'user'],
    'GET /api/children/{id}/location/history' => ['family-child-history', 'user'],
    'GET /api/geofences' => ['family-geofences', 'user'],
    'POST /api/geofences' => ['family-geofence-create', 'user'],
    'PUT /api/geofences/{id}' => ['family-geofence-update', 'user'],
    'PATCH /api/geofences/{id}' => ['family-geofence-toggle', 'user'],
    'DELETE /api/geofences/{id}' => ['family-geofence-delete', 'user'],
    'GET /api/emergency-contacts' => ['family-emergency-contacts', 'user'],
    'POST /api/emergency-contacts' => ['family-contact-create', 'user'],
    'PUT /api/emergency-contacts/{id}' => ['family-contact-update', 'user'],
    'DELETE /api/emergency-contacts/{id}' => ['family-contact-delete', 'user'],
    'GET /api/guardians' => ['family-guardians', 'user'],
    'POST /api/guardians' => ['family-guardian-create', 'user'],
    'PUT /api/guardians/{id}/permissions' => ['family-guardian-update', 'user'],
    'DELETE /api/guardians/{id}' => ['family-guardian-delete', 'user'],
    'GET /api/sos' => ['family-sos-events', 'user'],
    'POST /api/sos/{id}/trigger' => ['family-sos-trigger', 'user'],
    'PATCH /api/sos/{id}/status' => ['family-sos-status', 'user'],
    'GET /api/notifications' => ['family-notifications', 'user'],
    'POST /api/notifications/{id}/read' => ['family-notification-read', 'user'],
    'POST /api/notifications/read-all' => ['family-notification-all', 'user'],
    'GET /api/online-classes' => ['class-list', 'admin'],
    'GET /api/online-classes/{id}' => ['class-detail', 'admin'],
    'GET /api/online-classes/public/{segment}' => ['class-public'],
    'POST /api/online-classes' => ['class-create', 'admin'],
    'PUT /api/online-classes/{id}' => ['class-update', 'admin'],
    'POST /api/online-classes/{id}/duplicate' => ['class-duplicate', 'admin'],
    'DELETE /api/online-classes/{id}' => ['class-delete', 'admin'],
    'GET /api/vocabulary' => ['vocabulary-list'],
    'GET /api/vocabulary/suggest' => ['vocabulary-suggest'],
    'GET /api/vocabulary/categories' => ['vocabulary-categories'],
    'GET /api/vocabulary/lookup/{segment}' => ['vocabulary-lookup'],
    'GET /api/vocabulary/{id}' => ['vocabulary-detail'],
    'POST /api/vocabulary' => ['vocabulary-create', 'admin'],
    'PUT /api/vocabulary/{id}' => ['vocabulary-update', 'admin'],
    'DELETE /api/vocabulary/{id}' => ['vocabulary-delete', 'admin'],
    'POST /api/vocabulary/bulk' => ['vocabulary-bulk', 'admin'],
    'POST /api/vocabulary/seed' => ['vocabulary-seed', 'admin'],
    'POST /api/create-order' => ['payment-create', null, 10],
    'POST /api/verify-payment' => ['payment-verify', null, 10],
    'POST /api/registration' => ['registration-submit', null, 10],
    'GET /api/registration' => ['registration-list', 'admin'],
    'GET /api/registration/stats' => ['registration-stats', 'admin'],
    'GET /api/registration/{id}' => ['registration-detail', 'admin'],
    'PUT /api/registration/{id}/status' => ['registration-status', 'admin'],
    'DELETE /api/registration/{id}' => ['registration-delete', 'admin'],
    'GET /api/site-settings' => ['site-settings'],
    'PUT /api/site-settings' => ['save-site-settings', 'admin'],
    'GET /api/files-api' => ['file-list', 'admin'],
    'GET /api/files-api/{id}' => ['file-detail', 'admin'],
    'GET /api/files-api/module/{segment}' => ['file-module', 'admin'],
    'GET /api/files-api/download/{id}' => ['file-download', 'admin'],
    'POST /api/files-api/upload' => ['file-upload', 'admin', 10],
    'POST /api/files-api/multiple-upload' => ['file-multiple-upload', 'admin', 10],
    'DELETE /api/files-api/{id}' => ['file-delete', 'admin'],
    'DELETE /api/files-api/permanent/{id}' => ['file-permanent-delete', 'admin'],
    'GET /api/resume' => ['file-resume'],
    'GET /api/resume-import/template' => ['resume-import-template'],
    'POST /api/resume-import' => ['resume-import-run', 'admin', 10],
    'GET /api/resume/info' => ['file-resume-info'],
    'POST /api/resume/upload' => ['file-resume-upload', 'admin', 10],
    'GET /uploads/{asset}' => ['file-public'],
    'GET /api/projects/{id}' => ['content-detail'],
];
foreach ($collections as $collection => $definition) {
    $base = "/api/$collection";
    $routes["GET $base"] = ['content-list'];
    $routes["POST $base"] = ['content-create', 'admin'];
    $routes["PUT $base/{id}"] = ['content-update', 'admin'];
    $routes["DELETE $base/{id}"] = ['content-delete', 'admin'];
}

$allowed = [];
$dispatch = null;
$id = null;
foreach ($routes as $route => $meta) {
    [$verb, $pattern] = explode(' ', $route, 2);
    $pattern = str_replace('\{id\}', '([0-9]{1,10})', preg_quote($pattern, '~'));
    $pattern = str_replace(
        ['\{segment\}', '\{asset\}'],
        ['([a-z0-9_%.-]+)', '([a-z0-9_-]+/(?:[0-9]{4}/[0-9]{2}/)?[a-f0-9]{32}\.[a-z0-9]+)'],
        $pattern
    );
    if (!preg_match("~^$pattern$~D", $path, $matches)) {
        continue;
    }
    $allowed[] = $verb;
    if ($method === $verb) {
        $dispatch = $meta;
        $id = str_contains($route, '{id}') ? (int) $matches[1] : null;
        $argument = $matches[1] ?? null;
    }
}

if (!$allowed) {
    return false;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
$origins = array_map('trim', explode(',', $_ENV['PORTFOLIO_CORS_ORIGINS'] ?? ''));
if ($origin !== null) {
    header('Vary: Origin', false);
    if (in_array($origin, $origins, true) && $origin !== '') {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: ' . implode(', ', $allowed));
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        if ($method === 'OPTIONS') {
            http_response_code(204);
            return true;
        }
    }
}

try {
    if ($dispatch === null) {
        header('Allow: ' . implode(', ', $allowed));
        throw new PortfolioException(405, 'Method not allowed.');
    }
    if ($id !== null && ($id === 0 || $id > 2147483647)) {
        throw new PortfolioException(404, 'Resource not found.');
    }
    [$action, $role, $limit] = array_pad($dispatch, 3, null);
    if ($action === 'realtime-http') {
        throw new PortfolioException(400, 'WebSocket connection required.');
    }
    if ($action === 'health') {
        Response::json(['status' => 'healthy', 'timestamp' => gmdate('Y-m-d\TH:i:s\Z')]);
        return true;
    }
    $repository = new PortfolioRepository(Database::connect());
    $auth = new PortfolioAuthService($repository);
    $content = new PortfolioContentService($repository, $collections);
    $user = $role === null ? null : $auth->authenticate($role === 'admin');
    if ($role !== null || str_starts_with($path, '/api/auth/')) {
        header('Cache-Control: no-store');
    }
    if ($limit !== null) {
        $scope = match (true) {
            $limit === 5 => 'auth',
            str_starts_with($action, 'file-') || $action === 'resume-import-run' => 'upload',
            str_starts_with($action, 'chatbot-') => 'chatbot',
            str_starts_with($action, 'payment-') || in_array($action, ['submit-contact', 'registration-submit'], true) => 'contact',
            default => $action,
        };
        $window = intdiv(time(), 60) * 60;
        $bucket = hash('sha256', $scope . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'local'));
        $hits = $repository->transaction(static function () use ($repository, $bucket, $window) {
            $repository->run('INSERT INTO portfolio_rate_limits (Bucket, WindowStart, Hits) VALUES (?, ?, 1)
                ON DUPLICATE KEY UPDATE Hits = Hits + 1', [$bucket, $window]);
            return $repository->one(
                'SELECT Hits FROM portfolio_rate_limits WHERE Bucket = ? AND WindowStart = ?',
                [$bucket, $window]
            )['Hits'];
        });
        if ($hits > $limit) {
            header('Retry-After: ' . max(1, $window + 60 - time()));
            throw new PortfolioException(429, 'Too many requests.');
        }
    }
    if ($action === 'resume-import-template') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="resume-pdf-format-guide.txt"');
        readfile(dirname(__DIR__) . '/config/resume-pdf-format-guide.txt');
        return true;
    }
    if ($action === 'resume-import-run') {
        $import = new ResumeImportService($repository, $content, $collections);
        PortfolioResponse::send($import->upload($_FILES['file'] ?? [], $_POST['replaceExisting'] ?? 'false'), 'Resume imported successfully.');
        return true;
    }
    if (str_starts_with($action, 'file-')) {
        require __DIR__ . '/portfolio-files.php';
        return true;
    }
    if ($action === 'class-list') {
        Response::json((new OnlineClassService($repository))->list($_GET));
        return true;
    }
    if (str_starts_with($action, 'vocabulary-')) {
        require __DIR__ . '/portfolio-vocabulary.php';
        return true;
    }
    if (str_starts_with($action, 'payment-') || str_starts_with($action, 'registration-')) {
        $payment = new RazorpayService();
        $registrations = new RegistrationService($repository, $payment, new SmtpService());
        [$data, $message] = match ($action) {
            'payment-create' => [$payment->order(PortfolioInput::body()), 'Success'],
            'payment-verify' => [$payment->verify(PortfolioInput::body()), 'Success'],
            'registration-submit' => [$registrations->submit(PortfolioInput::body()), 'Registration submitted successfully.'],
            'registration-list' => [$registrations->list($_GET['status'] ?? null), 'Success'],
            'registration-detail' => [$registrations->detail($id), 'Success'],
            'registration-status' => [$registrations->status($id, PortfolioInput::body()), 'Status updated.'],
            'registration-delete' => [$registrations->delete($id), 'Registration deleted.'],
            'registration-stats' => [$registrations->stats(), 'Success'],
        };
        PortfolioResponse::send($data, $message);
        return true;
    }
    if (str_starts_with($action, 'family-')) {
        require __DIR__ . '/portfolio-family.php';
        return true;
    }
    if (str_starts_with($action, 'outreach-')) {
        $outreach = new HrOutreachService($repository, new SmtpService());
        [$data, $message] = match ($action) {
            'outreach-send' => [$outreach->send(PortfolioInput::body()), 'Job application email sent to HR successfully.'],
            'outreach-list' => [$outreach->list($_GET), 'Success'],
            'outreach-detail' => [$outreach->detail($id), 'Success'],
            'outreach-delete' => [$outreach->delete($id), 'Outreach log entry deleted.'],
            'outreach-stats' => [$outreach->stats(), 'Success'],
            'outreach-templates' => [$outreach->templates(), 'Success'],
        };
        PortfolioResponse::send($data, $message);
        return true;
    }
    if (str_starts_with($action, 'chatbot-')) {
        require __DIR__ . '/portfolio-chatbot.php';
        return true;
    }
    $body = in_array($method, ['POST', 'PUT'], true) && !in_array($action, ['mark-contact-read', 'class-duplicate'], true)
        ? PortfolioInput::body() : [];
    $token = null;
    if (in_array($action, ['logout', 'refresh'], true)) {
        $token = PortfolioInput::validate($body, ['RefreshToken' => ['required', 500, null]])['RefreshToken'];
    }
    $module = explode('/', $path)[2];
    $label = $collections[$module][1] ?? '';
    [$data, $message] = match ($action) {
        'login' => [$auth->login($body), 'Success'],
        'register' => [$auth->register($body), 'Registration successful.'],
        'refresh' => [$auth->refresh($token), 'Success'],
        'logout' => [$auth->logout($token), 'Logged out successfully.'],
        'me' => [['user' => $auth->userInfo($user)], 'User profile.'],
        'change-password' => [$auth->changePassword($user, $body), 'Password changed successfully.'],
        'profile' => [$content->profile(), 'Success'],
        'save-profile' => [$content->profile($body), 'Profile updated.'],
        'submit-contact' => [$content->submitContact($body), 'Message sent.'],
        'contact-messages' => [$content->contactMessages($_GET['isRead'] ?? null), 'Success'],
        'mark-contact-read' => [$content->markContactRead($id), 'Message marked as read.'],
        'delete-contact' => [$content->deleteContact($id), 'Message deleted.'],
        'site-settings' => [(new PortfolioSettingsService($repository))->get(), 'Success'],
        'save-site-settings' => [(new PortfolioSettingsService($repository))->save($body), 'Success'],
        'class-detail' => [(new OnlineClassService($repository))->detail($id), 'Success'],
        'class-public' => [(new OnlineClassService($repository))->publicClass(rawurldecode($argument)), 'Success'],
        'class-create' => [(new OnlineClassService($repository))->save(null, $body), 'Online class created.'],
        'class-update' => [(new OnlineClassService($repository))->save($id, $body), 'Online class updated.'],
        'class-duplicate' => [(new OnlineClassService($repository))->duplicate($id), 'Online class duplicated.'],
        'class-delete' => [(new OnlineClassService($repository))->delete($id), 'Online class deleted.'],
        'dashboard' => [$content->dashboard(), 'Success'],
        'content-list' => [$content->listing($module, $_GET), 'Success'],
        'content-detail' => [$content->find($module, $id), 'Success'],
        'content-create' => [$content->save($module, null, $body), "$label created."],
        'content-update' => [$content->save($module, $id, $body), "$label updated."],
        'content-delete' => [$content->delete($module, $id), "$label deleted."],
    };
    PortfolioResponse::send($data, $message);
} catch (PortfolioException $error) {
    if ($error->status === 401) {
        header('WWW-Authenticate: Bearer');
    }
    PortfolioResponse::send(null, $error->getMessage(), $error->status);
} catch (Throwable $error) {
    error_log('Portfolio API failure: ' . $error::class . ' code ' . $error->getCode() . ' at ' . basename($error->getFile()) . ':' . $error->getLine());
    PortfolioResponse::send(null, 'An unexpected error occurred.', 500);
}
return true;
