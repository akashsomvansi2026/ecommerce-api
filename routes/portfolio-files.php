<?php

declare(strict_types=1);

use App\Exceptions\PortfolioException;
use App\Helpers\Response;
use App\Services\PortfolioFileService;

$root = $_ENV['PORTFOLIO_UPLOAD_ROOT'] ?? '';
$files = new PortfolioFileService($repository, $root !== '' ? $root : dirname(__DIR__) . '/storage/uploads');

if (in_array($action, ['file-download', 'file-public', 'file-resume'], true)) {
    match ($action) {
        'file-download' => $files->serveDownload($id),
        'file-public' => $files->serveUpload($uri),
        'file-resume' => $files->resume(false),
    };
    return;
}

$module = strtolower(is_string($_POST['module'] ?? null) ? $_POST['module'] : '');
if ($action === 'file-multiple-upload') {
    $input = $_FILES['files'] ?? [];
    if (!is_array($input['name'] ?? null)) {
        throw new PortfolioException(400, 'Send multiple uploads using files[] fields.');
    }
    $uploads = [];
    foreach ($input['name'] as $index => $name) {
        $uploads[] = ['name' => $name, 'error' => $input['error'][$index], 'tmp_name' => $input['tmp_name'][$index]];
    }
    $result = $files->upload($uploads, $module);
    foreach ($result as &$item) {
        unset($item['fileId']);
    }
    unset($item);
} elseif ($action === 'file-upload' || $action === 'file-resume-upload') {
    $resume = $action === 'file-resume-upload';
    $input = $_FILES['file'] ?? [];
    if ($resume && (!is_string($input['name'] ?? null) || !str_ends_with(strtolower($input['name']), '.pdf'))) {
        throw new PortfolioException(400, 'Resume must be a PDF file.');
    }
    $result = $files->upload([$input], $resume ? 'resume' : $module, $resume)[0];
    if ($resume) {
        $result = ['success' => true, 'url' => $result['publicUrl'], 'fileId' => $result['fileId']];
    } else {
        unset($result['fileId']);
    }
} else {
    $result = match ($action) {
        'file-list' => $files->list($_GET),
        'file-detail' => $files->details($id),
        'file-module' => $files->module(rawurldecode($argument)),
        'file-delete' => $files->delete($id, false),
        'file-permanent-delete' => $files->delete($id, true),
        'file-resume-info' => $files->resume(true),
    };
}
Response::json($result);
