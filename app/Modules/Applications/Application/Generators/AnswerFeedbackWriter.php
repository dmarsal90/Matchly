<?php

declare(strict_types=1);

namespace App\Modules\Applications\Application\Generators;

use App\Modules\AI\Application\AiGateway;
use App\Modules\AI\Domain\Enums\AiTask;
use App\Modules\AI\Domain\Exceptions\AiUnavailable;
use App\Modules\Applications\Domain\Data\ResumeData;
use App\Modules\Applications\Domain\Enums\ContentSource;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Profiles\Domain\Services\SkillCatalog;
use Locale;

/**
 * Grades the answers the person practised: a 0-100 score, what to improve and
 * a model answer. Without AI the score comes from plain checks and the model is
 * the STAR outline of their own CV. With AI every answer goes in one request,
 * and a model answer naming skills or figures the person never wrote is dropped.
 *
 * @phpstan-type Note array{key?: string, text?: string}
 * @phpstan-type Feedback array{score: int, strengths: list<Note>, improvements: list<Note>, model_answer: string|null}
 * @phpstan-type Item array{question: string, skill: string|null, star: array<string, string|null>|null, answer: string}
 */
final readonly class AnswerFeedbackWriter
{
    private const int MIN_WORDS = 40;

    private const int MAX_WORDS = 250;

    public function __construct(private AiGateway $ai, private SkillCatalog $catalog) {}

    /**
     * @param  list<Item>  $items
     * @return array{results: list<array{feedback: Feedback, source: ContentSource}>, aiError: string|null}
     */
    public function write(User $user, array $items, ResumeData $resume, string $language, bool $useAi): array
    {
        $locale = in_array($language, CoverLetterWriter::TEMPLATE_LANGUAGES, true) ? $language : 'en';
        $results = array_map(fn (array $item): array => ['feedback' => $this->checks($item, $locale), 'source' => ContentSource::Rules], $items);

        if (! $useAi || $items === []) {
            return ['results' => $results, 'aiError' => null];
        }

        try {
            $response = $this->ai->run(AiTask::InterviewFeedback, (string) json_encode([
                'language' => Locale::getDisplayLanguage($language, 'en') ?: $language,
                'candidate_skills' => $resume->skills,
                'candidate_experience' => array_map(fn (array $position): array => [
                    'title' => $position['title'],
                    'company' => $position['company'],
                    'highlights' => array_slice($position['bullets'], 0, 5),
                ], array_slice($resume->experience, 0, 5)),
                'answers' => array_map(fn (int $index, array $item): array => ['index' => $index, 'question' => $item['question'], 'answer' => $item['answer']], array_keys($items), $items),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $user);
        } catch (AiUnavailable $exception) {
            return ['results' => $results, 'aiError' => $exception->reason];
        }

        $notes = fn (mixed $list): array => array_values(array_map(
            fn (string $text): array => ['text' => $text],
            array_filter(array_map(fn (mixed $note): string => is_string($note) ? trim($note) : '', (array) $list), fn (string $text): bool => $text !== ''),
        ));

        foreach ((array) ($response->data['answers'] ?? []) as $graded) {
            $index = is_array($graded) ? ($graded['index'] ?? null) : null;
            if (! is_int($index) || ! isset($items[$index], $results[$index]) || ! is_numeric($graded['score'] ?? null)) {
                continue;
            }

            $model = trim((string) ($graded['model_answer'] ?? ''));
            $results[$index] = ['source' => ContentSource::Ai, 'feedback' => [
                'score' => max(0, min(100, (int) $graded['score'])),
                'strengths' => $notes($graded['strengths'] ?? []),
                'improvements' => $notes($graded['improvements'] ?? []),
                'model_answer' => $model !== '' && $this->backed($model, $resume->plainText()."\n".$items[$index]['answer']) ? $model : $results[$index]['feedback']['model_answer'],
            ]];
        }

        return ['results' => $results, 'aiError' => null];
    }

    /** Every known skill and every figure in the text must come from the person. */
    private function backed(string $text, string $own): bool
    {
        preg_match_all('/\d+/', $text, $figures);
        preg_match_all('/\d+/', $own, $known);

        return array_diff($figures[0], $known[0]) === []
            && array_diff(array_keys($this->catalog->detectIn($text)), array_keys($this->catalog->detectIn($own))) === [];
    }

    /**
     * The question's STAR outline from the CV, with the blanks left for the person.
     *
     * @param  array<string, string|null>|null  $star
     */
    private function outline(?array $star, string $locale): string
    {
        $t = fn (string $key): string => (string) __("interview_prep.questions.{$key}", [], $locale);

        return implode("\n", array_map(
            fn (string $part): string => $t($part).': '.($star[$part] ?? '['.$t('fill_in').']'),
            ['situation', 'task', 'action', 'result'],
        ));
    }

    /**
     * @param  Item  $item
     * @return Feedback
     */
    private function checks(array $item, string $locale): array
    {
        ['answer' => $answer, 'skill' => $skill] = $item;
        $strengths = [];
        $improvements = [];

        $words = count(preg_split('/\s+/u', trim($answer), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($words < self::MIN_WORDS) {
            $improvements[] = ['key' => 'too_short'];
        } elseif ($words > self::MAX_WORDS) {
            $improvements[] = ['key' => 'too_long'];
        } else {
            $strengths[] = ['key' => 'good_length'];
        }

        // A number, a percentage or a duration is the cheapest sign of a concrete result.
        preg_match('/\d/u', $answer) === 1 ? $strengths[] = ['key' => 'has_numbers'] : $improvements[] = ['key' => 'add_result'];

        if ($skill !== null && $skill !== '') {
            mb_stripos($answer, $skill) !== false ? $strengths[] = ['key' => 'names_skill'] : $improvements[] = ['key' => 'name_skill'];
        }

        // Weights of the checks passed: length 40, a figure 30, the skill 30 (60/40 when no skill is asked).
        $asksSkill = $skill !== null && $skill !== '';
        $passed = array_column($strengths, 'key');
        $score = (in_array('good_length', $passed, true) ? ($asksSkill ? 40 : 60) : 0)
            + (in_array('has_numbers', $passed, true) ? ($asksSkill ? 30 : 40) : 0)
            + (in_array('names_skill', $passed, true) ? 30 : 0);

        return ['score' => $score, 'strengths' => $strengths, 'improvements' => $improvements, 'model_answer' => $this->outline($item['star'], $locale)];
    }
}
