<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use PDOException;
use stdClass;

final class ChatbotService
{
    private const KNOWLEDGE = 'ChatbotKnowledgeItems';
    private const INTENTS = 'ChatbotIntents';

    public function __construct(private PortfolioRepository $repository) {}

    public function knowledge(array $query, bool $admin): array
    {
        $values = PortfolioInput::validate(array_change_key_case($query), [
            'Search' => ['?string', 500, null], 'Q' => ['?string', 500, null], 'Category' => ['?string', 100, null],
        ]);
        $clauses = ['1 = 1'];
        $parameters = [];
        $active = $admin ? $this->boolFilter($query['isActive'] ?? null) : true;
        if ($active !== null) {
            $clauses[] = 'IsActive = ?';
            $parameters[] = $active;
        }
        if (trim($values['Category'] ?? '') !== '') {
            $clauses[] = 'Category = ?';
            $parameters[] = $values['Category'];
        }
        $term = self::normalized($values['Search'] ?? $values['Q'] ?? '');
        if ($term !== '') {
            $clauses[] = '(LOCATE(?, NormalizedQuestion) > 0 OR LOCATE(?, LOWER(Answer)) > 0
                OR LOCATE(?, LOWER(Keywords)) > 0 OR LOCATE(?, LOWER(Tags)) > 0 OR LOCATE(?, LOWER(AlternativeQuestions)) > 0)';
            array_push($parameters, $term, $term, $term, $term, $term);
        }
        return $this->page(self::KNOWLEDGE, $clauses, $parameters, 'Priority DESC, Category, Question, Id', $query);
    }

    public function categories(): array
    {
        return array_column($this->repository->all(
            'SELECT DISTINCT Category FROM portfolio_ChatbotKnowledgeItems WHERE IsActive = 1 ORDER BY Category'
        ), 'Category');
    }

    public function saveKnowledge(?int $id, array $body): array
    {
        try {
            return $this->repository->transaction(fn () => $this->writeKnowledge($id, $body))[0];
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new PortfolioException(400, 'Another chatbot answer already uses this question.');
            }
            throw $error;
        }
    }

    private function writeKnowledge(?int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Question' => ['required', 500, null], 'Answer' => ['required', 3000, null],
            'Keywords' => ['string', 1000, ''], 'Category' => ['string', 100, ''], 'Tags' => ['string', 500, ''],
            'Language' => ['string', 10, 'en'], 'AlternativeQuestions' => ['string', 2000, ''],
            'IsActive' => ['bool', 0, true], 'Priority' => ['int', 0, 0], 'ResolveQueryId' => ['?int', 0, null],
        ]);
        $resolve = $fields['ResolveQueryId'];
        unset($fields['ResolveQueryId']);
        $fields = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $fields);
        $fields['NormalizedQuestion'] = self::normalized($fields['Question']);
        if ($fields['NormalizedQuestion'] === '') {
            throw new PortfolioException(400, 'Question requires words.');
        }
        $fields['Category'] = $fields['Category'] ?: 'General';
        $fields['Language'] = strtolower($fields['Language']) ?: 'en';
        $match = $this->repository->one(
            'SELECT Id, Version FROM portfolio_ChatbotKnowledgeItems WHERE NormalizedQuestion = ? FOR UPDATE',
            [$fields['NormalizedQuestion']]
        );
        $upsert = $id === null;
        if ($id === null && $match) {
            $id = $match['Id'];
        } elseif ($id !== null && $match && $id !== $match['Id']) {
            throw new PortfolioException(400, 'Another chatbot answer already uses this question.');
        }
        $new = $id === null;
        if ($new) {
            $id = $this->repository->insert(self::KNOWLEDGE, $fields + [
                'CreatedAtUtc' => self::now(), 'Version' => 1, 'UsageCount' => 0,
            ]);
        } else {
            $row = $this->find(self::KNOWLEDGE, $id, 'Chatbot answer', true);
            $this->repository->update(self::KNOWLEDGE, $id, $fields + [
                'UpdatedAtUtc' => self::now(), 'Version' => $row['Version'] + 1,
            ]);
        }
        if ($resolve !== null && ($item = $this->repository->one('SELECT Id, Query FROM portfolio_ChatbotQueries WHERE Id = ?', [$resolve]))) {
            $where = $upsert ? 'LOWER(Query) = LOWER(?)' : 'Id = ?';
            $this->repository->run("UPDATE portfolio_ChatbotQueries SET IsReviewed = 1, WasAnswered = 1,
                MatchedAnswer = ?, ChatbotKnowledgeItemId = ? WHERE $where",
                [$fields['Answer'], $id, $upsert ? $item['Query'] : $resolve]
            );
        }
        return [$this->dto($this->find(self::KNOWLEDGE, $id, 'Chatbot answer')), $new];
    }

    public function deleteKnowledge(int $id): void
    {
        $this->delete(self::KNOWLEDGE, $id, 'Chatbot answer');
    }

    public function bulk(array $body): array
    {
        $items = $body['items'] ?? [];
        if (!is_array($items) || !array_is_list($items) || count($items) > 500) {
            throw new PortfolioException(400, 'Invalid knowledge item list.');
        }
        $result = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        foreach ($items as $index => $item) {
            try {
                if (!$item instanceof stdClass) {
                    throw new PortfolioException(400, 'Invalid knowledge item.');
                }
                $data = array_change_key_case((array) $item);
                [, $new] = $this->repository->transaction(fn () => $this->writeKnowledge(null, $data));
                $result[$new ? 'inserted' : 'updated']++;
            } catch (PortfolioException $error) {
                $result['skipped']++;
                $result['errors'][] = 'Entry ' . ($index + 1) . '. ' . $error->getMessage();
            }
        }
        return $result;
    }

    public function autoTrain(): array
    {
        $items = [];
        foreach ([
            ['Projects', 'Title', 'Description', 'What is %s?', 'Projects'],
            ['ServiceOfferings', 'Title', 'Description', 'What does the %s service offer?', 'Services'],
            ['Experiences', 'Position', 'Description', 'What did Akash do as %s?', 'Experience'],
            ['Educations', 'Degree', 'Institution', 'Where did Akash study %s?', 'Education'],
        ] as [$table, $label, $answer, $template, $category]) {
            $quoted = PortfolioRepository::table($table);
            $rows = $this->repository->all("SELECT $label, $answer FROM $quoted ORDER BY Id LIMIT 100");
            foreach ($rows as $row) {
                if (trim($row[$answer]) !== '') {
                    $items[] = (object) ['question' => sprintf($template, $row[$label]),
                        'answer' => mb_substr($row[$answer], 0, 3000), 'category' => $category, 'keywords' => $row[$label]];
                }
            }
        }
        $profile = $this->repository->one('SELECT FullName, Title, ShortBio FROM portfolio_Profiles ORDER BY Id LIMIT 1');
        if ($profile) {
            $items[] = (object) ['question' => 'Who is Akash?', 'answer' => trim($profile['FullName'] . ' — '
                . $profile['Title'] . '. ' . $profile['ShortBio']), 'category' => 'Profile'];
        }
        return $this->bulk(['items' => $items]);
    }

    public function queries(array $query): array
    {
        $clauses = ['1 = 1'];
        $parameters = [];
        foreach (['wasAnswered' => 'WasAnswered', 'isReviewed' => 'IsReviewed'] as $parameter => $column) {
            $value = $this->boolFilter($query[$parameter] ?? null);
            if ($value !== null) {
                $clauses[] = "$column = ?";
                $parameters[] = $value;
            }
        }
        return $this->page('ChatbotQueries', $clauses, $parameters, 'CreatedAtUtc DESC, Id DESC', $query);
    }

    public function review(int $id): void
    {
        $query = $this->find('ChatbotQueries', $id, 'Chatbot query');
        $this->repository->run('UPDATE portfolio_ChatbotQueries SET IsReviewed = 1 WHERE LOWER(Query) = LOWER(?)', [$query['Query']]);
    }

    public function intents(): array
    {
        return array_map($this->intentDto(...), $this->repository->all(
            'SELECT * FROM portfolio_ChatbotIntents WHERE IsActive = 1 ORDER BY Priority DESC, Name, Id'
        ));
    }

    public function saveIntent(?int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Name' => ['required', 100, null], 'Description' => ['string', 500, ''],
            'Keywords' => ['string', 1000, ''], 'Synonyms' => ['string', 1000, ''],
            'FallbackResponse' => ['string', 1000, ''], 'Priority' => ['int', 0, 0], 'IsActive' => ['bool', 0, true],
        ]);
        $fields['NormalizedName'] = self::normalized($fields['Name']);
        $fields['Keywords'] = mb_strtolower($fields['Keywords']);
        $fields['Synonyms'] = mb_strtolower($fields['Synonyms']);
        try {
            if ($id === null) {
                $id = $this->repository->insert(self::INTENTS, $fields + [
                    'CreatedAtUtc' => self::now(), 'UsageCount' => 0,
                ]);
            } else {
                $this->find(self::INTENTS, $id, 'Intent');
                $this->repository->update(self::INTENTS, $id, $fields + ['UpdatedAtUtc' => self::now()]);
            }
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new PortfolioException(400, 'Intent already exists.');
            }
            throw $error;
        }
        return $this->intentDto($this->find(self::INTENTS, $id, 'Intent'));
    }

    public function deleteIntent(int $id): void
    {
        $this->delete(self::INTENTS, $id, 'Intent');
    }

    public function suggestions(mixed $intent): array
    {
        $name = PortfolioInput::validate(['intent' => $intent], ['Intent' => ['string', 100, '']])['Intent'];
        $rows = $this->repository->all('SELECT Question FROM portfolio_ChatbotKnowledgeItems WHERE IsActive = 1
            ORDER BY (LOWER(Category) = ?) DESC, Priority DESC, UsageCount DESC, Id LIMIT 5', [mb_strtolower($name)]
        );
        return ['questions' => array_column($rows, 'Question'), 'basedOnIntent' => $name];
    }

    public function ask(array $body): array
    {
        $started = hrtime(true);
        $fields = PortfolioInput::validate($body, [
            'Query' => ['required', 1000, null], 'SessionId' => ['?string', 100, null],
        ]);
        $query = trim($fields['Query']);
        $normalized = self::normalized($query);
        if (mb_strlen($normalized) < 2) {
            throw new PortfolioException(400, 'Please enter a valid question.');
        }
        $session = $this->session($fields['SessionId'] ?? bin2hex(random_bytes(16)));
        $language = preg_match('/\p{Devanagari}/u', $query) ? 'hi' : 'en';
        $knowledge = $this->repository->all('SELECT * FROM portfolio_ChatbotKnowledgeItems
            WHERE IsActive = 1 ORDER BY (NormalizedQuestion = ?) DESC, (Language = ?) DESC, Priority DESC, Id LIMIT 1000',
            [$normalized, $language]);
        $best = null;
        $score = 0.0;
        foreach ($knowledge as $row) {
            foreach ([$row['NormalizedQuestion'], ...preg_split('/[,;\r\n]+/', $row['AlternativeQuestions'])] as $candidate) {
                $candidate = self::normalized($candidate);
                if ($candidate === '') {
                    continue;
                }
                $value = self::score($normalized, $candidate);
                if ($value > $score) {
                    $best = $row;
                    $score = $value;
                }
            }
            if ($score === 1.0) {
                break;
            }
        }
        if ($score < 0.55) {
            $best = null;
        }
        $intent = 'general';
        $intentId = null;
        $fallback = null;
        foreach ($this->intents() as $candidate) {
            $keywords = preg_split('/[,;\r\n]+/', $candidate['name'] . ',' . $candidate['keywords'] . ',' . $candidate['synonyms']);
            foreach ($keywords as $keyword) {
                $keyword = self::normalized($keyword);
                if ($keyword !== '' && str_contains(" $normalized ", " $keyword ")) {
                    $intent = $candidate['name'];
                    $intentId = $candidate['id'];
                    $fallback = $candidate['fallbackResponse'] ?: null;
                    break 2;
                }
            }
        }
        $answer = $best['Answer'] ?? $fallback;
        if (!$answer && preg_match('/^(hi|hello|hey|namaste|good morning|good evening)$/uD', $normalized)) {
            $intent = 'greeting';
            $answer = 'Hello! Ask me about Akash, his skills, projects, or services.';
            $score = 1.0;
        }
        if (!$answer && preg_match('/^(?:meaning of|define) (.+)$/uD', $normalized, $lookup)) {
            $result = (new VocabularyService($this->repository))->lookup($lookup[1]);
            if ($result && $result['meaning'] !== '') {
                $intent = 'vocabulary';
                $answer = $result['meaning'];
                $score = 1.0;
            }
        }
        if (!$answer && preg_match('/\b(projects|skills|services|experience|education)\b/u', $normalized, $topic)) {
            [$table, $column] = match ($topic[1]) {
                'projects' => ['Projects', 'Title'], 'skills' => ['Skills', 'Name'],
                'services' => ['ServiceOfferings', 'Title'], 'experience' => ['Experiences', 'Position'],
                'education' => ['Educations', 'Degree'],
            };
            $data = $this->repository->all('SELECT ' . $column . ' FROM ' . PortfolioRepository::table($table) . ' ORDER BY Id LIMIT 6');
            if ($data) {
                $intent = $topic[1];
                $answer = 'From the portfolio:' . "\n" . implode("\n", array_map(static fn (array $row) => '- ' . $row[$column], $data));
                $score = 0.9;
            }
        }
        $answered = $answer !== null && $answer !== '';
        $answer = $answered ? $answer : 'I could not find an answer in the portfolio. Try rephrasing your question or use the contact form.';
        $confidence = $answered ? max($score, 0.9) : $score;
        $id = $this->repository->transaction(function () use ($query, $session, $best, $answer, $answered, $confidence, $intent, $intentId, $language, $started) {
            $now = self::now();
            $knowledgeId = $best['Id'] ?? null;
            $log = ['Query' => $query, 'WasAnswered' => $answered, 'MatchedAnswer' => mb_substr($answer, 0, 3000),
                'ChatbotKnowledgeItemId' => $knowledgeId, 'IsReviewed' => $answered, 'CreatedAtUtc' => $now];
            $existing = $this->repository->one('SELECT Id FROM portfolio_ChatbotQueries WHERE LOWER(Query) = LOWER(?) ORDER BY Id LIMIT 1', [$query]);
            if ($existing) {
                $id = $existing['Id'];
                $this->repository->update('ChatbotQueries', $id, $log);
            } else {
                $id = $this->repository->insert('ChatbotQueries', $log);
            }
            $conversation = $this->repository->one(
                'SELECT Id, MessageCount FROM portfolio_ChatbotConversations WHERE SessionId = ? AND IsActive = 1 ORDER BY Id LIMIT 1 FOR UPDATE',
                [$session]
            );
            if ($conversation) {
                $conversationId = $conversation['Id'];
                $this->repository->update('ChatbotConversations', $conversationId, [
                    'MessageCount' => $conversation['MessageCount'] + 2, 'LastIntent' => $intent, 'UpdatedAtUtc' => $now,
                ]);
            } else {
                $conversationId = $this->repository->insert('ChatbotConversations', [
                    'SessionId' => $session, 'MessageCount' => 2, 'LastIntent' => $intent, 'IsActive' => true,
                    'StartedAtUtc' => $now, 'CreatedAtUtc' => $now,
                ]);
            }
            foreach (['user' => $query, 'bot' => $answer] as $role => $message) {
                $this->repository->insert('ChatbotConversationMessages', [
                    'ConversationId' => $conversationId, 'Role' => $role, 'Content' => mb_substr($message, 0, 5000),
                    'Intent' => $intent, 'ConfidenceScore' => $confidence, 'KnowledgeItemId' => $knowledgeId, 'CreatedAtUtc' => $now,
                ]);
            }
            if ($knowledgeId !== null) {
                $this->repository->run('UPDATE portfolio_ChatbotKnowledgeItems SET UsageCount = UsageCount + 1, UpdatedAtUtc = ? WHERE Id = ?', [$now, $knowledgeId]);
            }
            if ($intentId !== null) {
                $this->repository->run('UPDATE portfolio_ChatbotIntents SET UsageCount = UsageCount + 1 WHERE Id = ?', [$intentId]);
            }
            $this->repository->insert('ChatbotAnalyticsEvents', [
                'EventType' => $answered ? 'answered_query' : 'unanswered_query', 'QueryText' => $query,
                'SessionId' => $session, 'IntentName' => $intent, 'Language' => $language, 'WasAnswered' => $answered,
                'ConfidenceScore' => $confidence, 'ResponseTimeMs' => (hrtime(true) - $started) / 1000000,
                'CreatedAtUtc' => $now,
            ]);
            return $id;
        });
        return ['answer' => $answer, 'answered' => $answered, 'knowledgeItemId' => $best['Id'] ?? null,
            'queryId' => $id, 'suggestedAction' => $answered ? 'answered' : 'needs-admin-answer',
            'intent' => $intent, 'confidenceScore' => $confidence, 'suggestedQuestions' => $this->suggestions($intent)['questions'],
            'sessionId' => $session, 'detectedLanguage' => $language];
    }

    public function conversation(string $session): array
    {
        $session = $this->session($session);
        $row = $this->repository->one('SELECT * FROM portfolio_ChatbotConversations WHERE SessionId = ? ORDER BY Id LIMIT 1', [$session]);
        if (!$row) {
            return ['id' => 0, 'sessionId' => $session, 'visitorIdentifier' => null, 'messageCount' => 0, 'lastIntent' => '',
                'isActive' => false, 'createdAtUtc' => '0001-01-01T00:00:00', 'updatedAtUtc' => null, 'messages' => []];
        }
        $result = $this->conversationDto($row);
        $result['messages'] = array_map($this->dto(...), $this->repository->all(
            'SELECT Id, Role, Content, Intent, ConfidenceScore, CreatedAtUtc FROM portfolio_ChatbotConversationMessages
             WHERE ConversationId = ? ORDER BY CreatedAtUtc, Id LIMIT 50',
            [$row['Id']]
        ));
        return $result;
    }

    public function conversations(array $query): array
    {
        [$page, $size] = $this->pagination($query);
        return array_map($this->conversationDto(...), $this->repository->all(
            'SELECT * FROM portfolio_ChatbotConversations ORDER BY CreatedAtUtc DESC, Id DESC LIMIT ? OFFSET ?',
            [$size, ($page - 1) * $size]
        ));
    }

    public function lead(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Name' => ['required', 100, null], 'Email' => ['email', 255, null],
            'Phone' => ['?string', 50, null], 'Company' => ['?string', 200, null],
            'Budget' => ['?string', 100, null], 'Timeline' => ['?string', 100, null],
            'ProjectDescription' => ['required', 2000, null], 'PreferredContactMethod' => ['string', 50, 'email'],
            'SessionId' => ['?string', 100, null],
        ]);
        $fields['Email'] = strtolower($fields['Email']);
        $id = $this->repository->insert('ChatbotLeads', $fields + [
            'Status' => 'new', 'IsContacted' => false, 'CreatedAtUtc' => self::now(),
        ]);
        $row = $this->find('ChatbotLeads', $id, 'Lead');
        unset($row['SessionId'], $row['ConversationContext'], $row['ContactedAtUtc'], $row['UpdatedAtUtc']);
        return $this->dto($row);
    }

    public function feedback(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'QueryId' => ['int', 0, null], 'IsPositive' => ['bool', 0, false],
            'Comment' => ['?string', 1000, null], 'SessionId' => ['?string', 100, null],
        ]);
        $this->find('ChatbotQueries', $fields['QueryId'], 'Query');
        $id = $this->repository->insert('ChatbotFeedbacks', $fields + ['CreatedAtUtc' => self::now()]);
        $row = $this->find('ChatbotFeedbacks', $id, 'Feedback');
        unset($row['SessionId']);
        return $this->dto($row);
    }

    private function page(string $tableName, array $clauses, array $values, string $order, array $query): array
    {
        [$page, $size] = $this->pagination($query);
        $table = PortfolioRepository::table($tableName);
        $where = implode(' AND ', $clauses);
        $total = (int) $this->repository->one("SELECT COUNT(*) AS total FROM $table WHERE $where", $values)['total'];
        $rows = $this->repository->all("SELECT * FROM $table WHERE $where ORDER BY $order LIMIT ? OFFSET ?",
            [...$values, $size, ($page - 1) * $size]);
        return ['items' => array_map($this->dto(...), $rows), 'page' => $page, 'pageSize' => $size, 'totalCount' => $total];
    }

    private function pagination(array $query): array
    {
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        $size = filter_var($query['pageSize'] ?? 20, FILTER_VALIDATE_INT);
        if ($page === false || $size === false) {
            throw new PortfolioException(400, 'Invalid pagination.');
        }
        return [max(1, min(100000, $page)), max(1, min(100, $size))];
    }

    private function boolFilter(mixed $value): ?bool
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !in_array(strtolower($value), ['true', 'false'], true)) {
            throw new PortfolioException(400, 'Invalid boolean filter.');
        }
        return strtolower($value) === 'true';
    }

    private function delete(string $table, int $id, string $label): void
    {
        if (!$this->repository->run('DELETE FROM ' . PortfolioRepository::table($table) . ' WHERE Id = ?', [$id])->rowCount()) {
            throw new PortfolioException(404, "$label not found.");
        }
    }

    private function find(string $table, int $id, string $label, bool $lock = false): array
    {
        $sql = 'SELECT * FROM ' . PortfolioRepository::table($table) . ' WHERE Id = ?';
        return $this->repository->one($sql . ($lock ? ' FOR UPDATE' : ''), [$id])
            ?? throw new PortfolioException(404, "$label not found.");
    }

    private function dto(array $row): array
    {
        foreach (['IsActive', 'IsReviewed', 'WasAnswered', 'IsContacted', 'IsPositive'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (bool) $row[$field];
            }
        }
        return PortfolioContentService::dto($row);
    }

    private function conversationDto(array $row): array
    {
        unset($row['StartedAtUtc'], $row['EndedAtUtc']);
        return $this->dto($row + ['Messages' => []]);
    }

    private function intentDto(array $row): array
    {
        unset($row['NormalizedName'], $row['UpdatedAtUtc']);
        return $this->dto($row);
    }

    private function session(string $session): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/D', $session)) {
            throw new PortfolioException(400, 'Invalid conversation session.');
        }
        return $session;
    }

    private static function normalized(string $value): string
    {
        return trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($value)));
    }

    private static function score(string $query, string $candidate): float
    {
        if ($query === $candidate) {
            return 1.0;
        }
        $left = array_unique(explode(' ', $query));
        $right = array_unique(explode(' ', $candidate));
        return (2 * count(array_intersect($left, $right))) / (count($left) + count($right));
    }

    private static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
