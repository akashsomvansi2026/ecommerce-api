<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use stdClass;

final class VocabularyService
{
    private const RULES = [
        'EnglishWord' => ['required', 200, null], 'HindiWord' => ['string', 200, ''],
        'PhoneticPronunciation' => ['string', 500, ''], 'Meaning' => ['string', 1000, ''],
        'ExampleSentence' => ['string', 1000, ''], 'Category' => ['string', 100, ''],
        'DifficultyLevel' => ['int', 0, 1], 'AudioUrl' => ['local-url', 500, ''],
        'SortOrder' => ['int', 0, 0],
    ];

    public function __construct(private PortfolioRepository $repository) {}

    public function list(array $query): array
    {
        $page = $this->integer($query['page'] ?? 1, 100000);
        $size = $this->integer($query['pageSize'] ?? 20, 100);
        $clauses = ['1 = 1'];
        $values = [];
        $filters = PortfolioInput::validate(array_change_key_case($query), [
            'Search' => ['?string', 500, null], 'Category' => ['?string', 100, null],
        ]);
        if (trim($filters['Search'] ?? '') !== '') {
            $term = mb_strtolower($filters['Search']);
            $clauses[] = '(LOCATE(?, LOWER(EnglishWord)) > 0 OR LOCATE(?, LOWER(HindiWord)) > 0 OR LOCATE(?, LOWER(Meaning)) > 0)';
            $values = [$term, $term, $term];
        }
        if (trim($filters['Category'] ?? '') !== '') {
            $clauses[] = 'Category = ?';
            $values[] = $filters['Category'];
        }
        if (isset($query['difficulty'])) {
            $clauses[] = 'DifficultyLevel = ?';
            $values[] = $this->integer($query['difficulty'], 5);
        }
        $conditions = implode(' AND ', $clauses);
        $rows = $this->repository->all(
            "SELECT * FROM portfolio_VocabularyWords WHERE $conditions ORDER BY SortOrder, EnglishWord, Id LIMIT ? OFFSET ?",
            [...$values, $size, ($page - 1) * $size]
        );
        $total = (int) $this->repository->one("SELECT COUNT(*) AS total FROM portfolio_VocabularyWords WHERE $conditions", $values)['total'];
        return ['success' => true, 'data' => array_map(self::dto(...), $rows), 'total' => $total,
            'page' => $page, 'pageSize' => $size, 'totalPages' => (int) ceil($total / $size)];
    }

    public function suggest(mixed $query): array
    {
        $term = PortfolioInput::validate(['q' => $query], ['Q' => ['string', 200, '']])['Q'];
        if (mb_strlen(trim($term)) < 2) {
            return [];
        }
        $term = mb_strtolower($term);
        return array_map(PortfolioContentService::dto(...), $this->repository->all(
            'SELECT Id, EnglishWord, HindiWord, PhoneticPronunciation, Category FROM portfolio_VocabularyWords
             WHERE LOCATE(?, LOWER(EnglishWord)) > 0 OR LOCATE(?, LOWER(HindiWord)) > 0 ORDER BY EnglishWord LIMIT 10',
            [$term, $term]
        ));
    }

    public function categories(): array
    {
        return array_column($this->repository->all(
            "SELECT DISTINCT Category FROM portfolio_VocabularyWords WHERE Category <> '' ORDER BY Category"
        ), 'Category');
    }

    public function detail(int $id): array
    {
        $row = $this->repository->one('SELECT * FROM portfolio_VocabularyWords WHERE Id = ?', [$id]);
        return self::dto($row ?? throw new PortfolioException(404, 'Vocabulary word not found.'));
    }

    public function save(?int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, self::RULES);
        $this->integer($fields['DifficultyLevel'], 5);
        $fields['UpdatedAt'] = gmdate('Y-m-d H:i:s');
        if ($id === null) {
            $id = $this->repository->insert('VocabularyWords', $fields + ['CreatedAt' => $fields['UpdatedAt']]);
        } else {
            $this->detail($id);
            $this->repository->update('VocabularyWords', $id, $fields);
        }
        return $this->detail($id);
    }

    public function delete(int $id): void
    {
        if (!$this->repository->run('DELETE FROM portfolio_VocabularyWords WHERE Id = ?', [$id])->rowCount()) {
            throw new PortfolioException(404, 'Vocabulary word not found.');
        }
    }

    public function lookup(string $word): ?array
    {
        $word = trim($word);
        if ($word === '' || mb_strlen($word) > 200) {
            return null;
        }
        $curl = curl_init('https://api.dictionaryapi.dev/api/v2/entries/en/' . rawurlencode($word));
        $response = '';
        curl_setopt_array($curl, [
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 524288) {
                    return 0;
                }
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            return null;
        }
        $entry = json_decode($response, true)[0] ?? null;
        if (!is_array($entry)) {
            return null;
        }
        $phonetic = $entry['phonetic'] ?? '';
        $audio = '';
        foreach ($entry['phonetics'] ?? [] as $variant) {
            $phonetic = $phonetic ?: ($variant['text'] ?? '');
            $url = $variant['audio'] ?? '';
            if (is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL)) {
                $audio = $url;
                if (preg_match('/(?:us|uk|au)\./', $audio)) {
                    break;
                }
            }
        }
        $meaning = '';
        foreach ($entry['meanings'] ?? [] as $definitions) {
            $meaning = $definitions['definitions'][0]['definition'] ?? '';
            if ($meaning !== '') {
                break;
            }
        }
        return ['englishWord' => $word, 'phonetic' => $phonetic, 'meaning' => $meaning, 'audioUrl' => $audio];
    }

    public function bulk(array $body, bool $seed = false): array
    {
        $words = $body['words'] ?? [];
        if (!is_array($words) || !array_is_list($words) || count($words) > ($seed ? 5000 : 1000)) {
            throw new PortfolioException(400, 'Invalid vocabulary word list.');
        }
        $options = PortfolioInput::validate($body, [
            'SkipExisting' => ['bool', 0, true], 'AutoFetchMissing' => ['bool', 0, false],
            'DefaultCategory' => ['string', 100, 'General'], 'DefaultDifficultyLevel' => ['?int', 0, 1],
        ]);
        $existing = $options['SkipExisting'] ? $this->existing() : [];
        $fields = [];
        $errors = [];
        $lookups = 0;
        $skipped = 0;
        foreach ($words as $index => $word) {
            try {
                if (!$word instanceof stdClass) {
                    throw new PortfolioException(400, 'Invalid vocabulary entry.');
                }
                $row = array_change_key_case((array) $word);
                $row = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $row);
                $row['category'] = ($row['category'] ?? '') ?: ($options['DefaultCategory'] ?: 'General');
                $row['difficultylevel'] ??= $options['DefaultDifficultyLevel'] ?? 1;
                $item = PortfolioInput::validate($row, self::RULES);
                $this->integer($item['DifficultyLevel'], 5);
                $key = mb_strtolower($item['EnglishWord']);
                if (isset($existing[$key])) {
                    $skipped++;
                    continue;
                }
                if ($options['AutoFetchMissing'] && (!$item['Meaning'] || !$item['PhoneticPronunciation'] || !$item['AudioUrl'])) {
                    if (++$lookups > 10) {
                        throw new PortfolioException(400, 'Submit at most 10 words requiring dictionary lookup per batch.');
                    }
                    $lookup = $this->lookup($item['EnglishWord']);
                    $item['Meaning'] = $item['Meaning'] ?: mb_substr($lookup['meaning'] ?? '', 0, 1000);
                    $item['PhoneticPronunciation'] = $item['PhoneticPronunciation'] ?: mb_substr($lookup['phonetic'] ?? '', 0, 500);
                    $item['AudioUrl'] = $item['AudioUrl'] ?: ($lookup['audioUrl'] ?? '');
                }
                $fields[] = $item;
                if ($options['SkipExisting']) {
                    $existing[$key] = true;
                }
            } catch (PortfolioException $error) {
                $errors[] = 'Entry ' . ($index + 1) . '. ' . $error->getMessage();
            }
        }
        return $this->repository->transaction(function () use ($words, $fields, $options, $errors, $skipped) {
            $seen = $options['SkipExisting'] ? $this->existing(true) : [];
            $sort = (int) $this->repository->one('SELECT COALESCE(MAX(SortOrder), 0) AS LastOrder FROM portfolio_VocabularyWords')['LastOrder'];
            $inserted = [];
            foreach ($fields as $item) {
                $key = mb_strtolower($item['EnglishWord']);
                if (isset($seen[$key])) {
                    $skipped++;
                    continue;
                }
                $sort++;
                $item['SortOrder'] = $item['SortOrder'] ?: $sort;
                $item['CreatedAt'] = $item['UpdatedAt'] = gmdate('Y-m-d H:i:s');
                $item['Id'] = $this->repository->insert('VocabularyWords', $item);
                $inserted[] = self::dto($item);
            }
            return ['totalReceived' => count($words), 'insertedCount' => count($inserted), 'skippedCount' => $skipped,
                'errorCount' => count($errors), 'errors' => $errors, 'insertedWords' => $inserted];
        });
    }

    public function seed(): array
    {
        $path = dirname(__DIR__, 2) . '/database/seeders/vocabulary.json';
        $words = json_decode(file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);
        return $this->bulk(['words' => $words], true);
    }

    private function existing(bool $lock = false): array
    {
        return array_fill_keys(array_column($this->repository->all(
            'SELECT LOWER(EnglishWord) AS Word FROM portfolio_VocabularyWords' . ($lock ? ' FOR UPDATE' : '')
        ), 'Word'), true);
    }

    private function integer(mixed $value, int $max): int
    {
        $result = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $max],
        ]) : false;
        return $result === false ? throw new PortfolioException(400, 'Invalid numeric parameter.') : $result;
    }

    private static function dto(array $row): array
    {
        foreach (['CreatedAt', 'UpdatedAt'] as $field) {
            $row[$field] = str_replace(' ', 'T', $row[$field]) . 'Z';
        }
        return PortfolioContentService::dto($row);
    }
}
