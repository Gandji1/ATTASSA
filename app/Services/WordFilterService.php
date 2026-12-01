<?php
namespace App\Services;

class WordFilterService
{
    private array $bannedWords = [];

    public function __construct()
    {
        // Charger depuis le setting ou un fichier
        $this->bannedWords = \App\Models\Setting::get('banned_words', []) ?? [];
    }

    public function contains(string $text): bool
    {
        $lower = mb_strtolower($text);
        foreach ($this->bannedWords as $word) {
            if (str_contains($lower, mb_strtolower($word))) {
                return true;
            }
        }
        return false;
    }

    public function filter(string $text, string $replacement = '***'): string
    {
        $lower = mb_strtolower($text);
        foreach ($this->bannedWords as $word) {
            $text = str_ireplace($word, str_repeat('*', mb_strlen($word)), $text);
        }
        return $text;
    }

    public function addWord(string $word): void
    {
        $words = $this->bannedWords;
        $words[] = mb_strtolower(trim($word));
        \App\Models\Setting::set('banned_words', array_unique($words));
        $this->bannedWords = $words;
    }

    public function removeWord(string $word): void
    {
        $words = array_filter($this->bannedWords, fn($w) => $w !== mb_strtolower($word));
        \App\Models\Setting::set('banned_words', array_values($words));
        $this->bannedWords = $words;
    }

    public function getBannedWords(): array
    {
        return $this->bannedWords;
    }
}
