<?php

declare(strict_types=1);

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Helpers\PortfolioResponse;
use App\Helpers\Response;
use App\Services\VocabularyService;

$vocabulary = new VocabularyService($repository);
if ($action === 'vocabulary-list') {
    Response::json($vocabulary->list($_GET));
    return;
}
if ($action === 'vocabulary-bulk') {
    $data = $vocabulary->bulk(PortfolioInput::body());
    PortfolioResponse::send($data, $data['insertedCount'] . ' vocabulary words imported successfully.');
    return;
}
[$data, $message] = match ($action) {
    'vocabulary-suggest' => [$vocabulary->suggest($_GET['q'] ?? ''), 'Success'],
    'vocabulary-categories' => [$vocabulary->categories(), 'Success'],
    'vocabulary-lookup' => [$vocabulary->lookup(rawurldecode($argument))
        ?? throw new PortfolioException(404, 'Word not found in dictionary.'), 'Success'],
    'vocabulary-detail' => [$vocabulary->detail($id), 'Success'],
    'vocabulary-create' => [$vocabulary->save(null, PortfolioInput::body()), 'Vocabulary word created.'],
    'vocabulary-update' => [$vocabulary->save($id, PortfolioInput::body()), 'Vocabulary word updated.'],
    'vocabulary-delete' => [$vocabulary->delete($id), 'Vocabulary word deleted.'],
    'vocabulary-seed' => [$vocabulary->seed() ? '500 category words seeded successfully.' : '', 'Success'],
};
PortfolioResponse::send($data, $message);
