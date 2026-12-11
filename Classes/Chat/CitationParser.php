<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

/**
 * Reads the `[n]` citations of a finished answer, so only the sources it cites are sent, and recognises the model's
 * refusal, which is the "no answer" text of the grounding rules.
 */
final class CitationParser
{
    private const CITATION = '/\[\s*(\d+(?:\s*,\s*\d+)*)\s*\]/';

    /**
     * @param int $sourceCount The number of sources given to the model; other numbers are ignored
     * @return list<int> Ascending, each number once
     */
    public function citedNumbers(string $answer, int $sourceCount): array
    {
        preg_match_all(self::CITATION, $answer, $matches);
        $numbers = [];
        foreach ($matches[1] as $group) {
            foreach (explode(',', $group) as $number) {
                $number = (int)trim($number);
                if ($number >= 1 && $number <= $sourceCount) {
                    $numbers[$number] = $number;
                }
            }
        }
        ksort($numbers);
        return array_values($numbers);
    }

    /**
     * True when the answer, without its citations, is the "no answer" text; case, whitespace and a final full stop
     * are not compared.
     */
    public function isRefusal(string $answer, string $noAnswerText): bool
    {
        $expected = $this->normalize($noAnswerText);
        return $expected !== '' && $this->normalize((string)preg_replace(self::CITATION, ' ', $answer)) === $expected;
    }

    private function normalize(string $text): string
    {
        return rtrim(mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $text))), '. ');
    }
}
