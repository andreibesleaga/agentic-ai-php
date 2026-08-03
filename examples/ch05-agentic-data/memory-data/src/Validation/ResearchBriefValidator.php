<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * Lane A of the dual-validator boundary (§5.3): the **LLM edge**.
 *
 * Walks {@see ResearchBriefSchema}'s rules over whatever the model returned
 * and either hands back a typed {@see ResearchBrief} or throws with every
 * violation listed. The message is formatted the way the TypeScript original
 * formats zod's issues — `field: problem | field: problem` — so it can be
 * handed straight back to the model on the next turn and acted on.
 *
 * This lane validates a handful of objects a minute and is allowed to be
 * expressive. {@see TelemetryValidator} is the other half of the story: the
 * same chapter, the same idea, a boundary with completely different economics.
 */
final class ResearchBriefValidator
{
    private const string FAILURE_PREFIX = 'LLM output validation failed: ';

    private readonly RuleChecker $checker;

    private readonly Values $values;

    public function __construct(private readonly ResearchBriefSchema $schema = new ResearchBriefSchema())
    {
        $this->checker = new RuleChecker();
        $this->values = new Values();
    }

    /**
     * @throws ValidationException when `$raw` is not a valid brief
     */
    public function validate(mixed $raw): ResearchBrief
    {
        if (!is_array($raw)) {
            throw new ValidationException(self::FAILURE_PREFIX . '(root): expected an object');
        }

        // zod's `.default([])` on relatedTopics: absent is legal, wrong is not.
        $raw['relatedTopics'] ??= [];

        $errors = [];
        foreach ($this->schema->rules() as $rule) {
            $violation = $this->checker->violation($rule, $raw[$rule->field] ?? null);
            if ($violation !== null) {
                $errors[] = $rule->field . ': ' . $violation;
            }
        }

        if ($errors !== []) {
            throw new ValidationException(self::FAILURE_PREFIX . implode(' | ', $errors));
        }

        return $this->hydrate($raw);
    }

    /**
     * Build the typed value from a payload the rules have already accepted.
     *
     * The wire `category` is a string; the `Category` the rest of the program
     * uses is an enum. This is the one line where the two meet — and
     * `Category::from()` is safe here precisely *because* the rule table has
     * already proved the value is one of the four.
     *
     * @param array<mixed, mixed> $raw
     */
    private function hydrate(array $raw): ResearchBrief
    {
        return new ResearchBrief(
            topic: $this->values->text($raw, 'topic'),
            summary: $this->values->text($raw, 'summary'),
            keyPoints: $this->values->textList($raw, 'keyPoints'),
            classification: new BriefClassification(
                category: Category::from($this->values->text($raw, 'category')),
                confidenceScore: $this->values->number($raw, 'confidenceScore'),
                relatedTopics: $this->values->textList($raw, 'relatedTopics'),
            ),
        );
    }
}
