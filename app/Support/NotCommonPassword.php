<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses a password that is easy to guess, without asking any outside
 * service: a common password or keyboard run, a common word with digits
 * around it ("password2026", "admin12345"), or one built on the account's
 * username or the company's code.
 */
class NotCommonPassword implements DataAwareRule, ValidationRule
{
    /**
     * Words that, with only digits added, make a guessable password.
     *
     * @var list<string>
     */
    private const COMMON_WORDS = [
        'password', 'passwd', 'passw', 'pass', 'qwerty', 'qwertyuiop', 'qwert', 'asdf', 'asdfgh', 'asdfghjkl', 'zxcvbn', 'zxcvbnm',
        'abc', 'abcd', 'abcde', 'abcdef', 'abcdefg', 'abcdefgh', 'admin', 'administrator', 'root', 'user', 'test', 'welcome', 'letmein',
        'iloveyou', 'love', 'hello', 'master', 'secret', 'login', 'super', 'superadmin', 'superpowers', 'company', 'a', 'aa', 'aaa', 'q', 'qq', 'x',
    ];

    /**
     * Keyboard runs that mix letters and digits.
     *
     * @var list<string>
     */
    private const COMMON_PASSWORDS = [
        '1q2w3e4r', '1q2w3e4r5t', '1q2w3e4r5t6y', 'q1w2e3r4', 'q1w2e3r4t5', 'q1w2e3r4t5y6', '1qaz2wsx', '1qaz2wsx3edc', 'zaq12wsx', 'zaq1xsw2',
        'qazwsx123', 'passw0rd', 'p@ssw0rd', 'p@ssword', 'pa55word', 'pa$$w0rd',
    ];

    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  list<string>  $personalWords  more of the account's own words (its username where the form has none)
     */
    public function __construct(private array $personalWords = []) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (self::isGuessable($value, $this->personalWords())) {
            $fail('validation.password.common')->translate();
        }
    }

    /**
     * Whether `$password` is common, or built on one of `$personalWords`.
     *
     * @param  list<string>  $personalWords
     */
    public static function isGuessable(string $password, array $personalWords = []): bool
    {
        $lower = mb_strtolower($password);
        $letters = preg_replace('/[^\p{L}]+/u', '', $lower);

        if (in_array($lower, self::COMMON_PASSWORDS, true) || in_array($letters, self::COMMON_WORDS, true)) {
            return true;
        }

        foreach ($personalWords as $word) {
            $word = mb_strtolower(trim($word));
            $wordLetters = preg_replace('/[^\p{L}]+/u', '', $word);

            // A short word ("ali") only when it is all the password's letters, so "Natalia2026x" stays allowed.
            if ($wordLetters !== '' && $letters === $wordLetters) {
                return true;
            }

            if (mb_strlen($word) >= 4 && str_contains($lower, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The account's username (typed in the form or the signed-in user's)
     * and the company's code.
     *
     * @return list<string>
     */
    private function personalWords(): array
    {
        return array_values(array_filter([
            ...$this->personalWords,
            is_string($this->data['username'] ?? null) ? $this->data['username'] : null,
            request()->user()?->username,
            tenant()?->getTenantKey(),
        ], fn (mixed $word): bool => is_string($word) && $word !== ''));
    }
}
