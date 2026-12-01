<?php

declare(strict_types=1);

use App\Helpers\PortfolioInput;
use App\Helpers\PortfolioResponse;
use App\Services\ChatbotService;

$chatbot = new ChatbotService($repository);
$op = substr($action, strlen('chatbot-'));
$body = in_array($method, ['POST', 'PUT'], true) && !in_array($op, ['auto-train', 'review'], true) ? PortfolioInput::body() : [];
if (in_array($op, ['ask', 'conversation', 'conversations', 'feedback', 'lead'], true)) {
    header('Cache-Control: no-store');
}
[$data, $message] = match ($op) {
    'ask' => [$chatbot->ask($body), 'Success'],
    'questions' => [$chatbot->knowledge($_GET, false), 'Success'],
    'categories' => [$chatbot->categories(), 'Success'],
    'suggest' => [$chatbot->suggestions($_GET['intent'] ?? ''), 'Success'],
    'intents' => [$chatbot->intents(), 'Success'],
    'conversation' => [$chatbot->conversation(rawurldecode($argument)), 'Success'],
    'feedback' => [$chatbot->feedback($body), 'Feedback submitted.'],
    'lead' => [$chatbot->lead($body), 'Lead captured successfully.'],
    'knowledge' => [$chatbot->knowledge($_GET, true), 'Success'],
    'knowledge-create' => [$chatbot->saveKnowledge(null, $body), 'Knowledge item created successfully.'],
    'knowledge-update' => [$chatbot->saveKnowledge($id, $body), 'Knowledge item updated successfully.'],
    'knowledge-delete' => [$chatbot->deleteKnowledge($id), 'Knowledge item deleted successfully.'],
    'auto-train' => [$chatbot->autoTrain(), 'Auto-training from portfolio completed successfully.'],
    'bulk' => [$chatbot->bulk($body), 'Bulk import completed.'],
    'queries' => [$chatbot->queries($_GET), 'Success'],
    'review' => [$chatbot->review($id), 'Query marked as reviewed.'],
    'intent-create' => [$chatbot->saveIntent(null, $body), 'Intent created.'],
    'intent-update' => [$chatbot->saveIntent($id, $body), 'Intent updated.'],
    'intent-delete' => [$chatbot->deleteIntent($id), 'Intent deleted.'],
    'conversations' => [$chatbot->conversations($_GET), 'Success'],
};
PortfolioResponse::send($data, $message);
