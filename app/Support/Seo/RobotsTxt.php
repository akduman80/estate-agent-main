<?php

namespace App\Support\Seo;

/**
 * public/robots.txt dosyasını okur ve bir botun bir adrese girip giremeyeceğini söyler.
 * Yalnızca okur; dosyayı değiştirmez.
 */
class RobotsTxt
{
    /** @var array<int, array{agents: array<int, string>, rules: array<int, array{allow: bool, path: string}>}> */
    private array $groups = [];

    /** @var array<int, string> */
    private array $sitemaps = [];

    public function __construct(private readonly string $content)
    {
        $this->parse();
    }

    public static function fromPublic(): self
    {
        $path = public_path('robots.txt');

        return new self(is_file($path) ? (string) file_get_contents($path) : '');
    }

    public function exists(): bool
    {
        return trim($this->content) !== '';
    }

    /** @return array<int, string> */
    public function sitemaps(): array
    {
        return $this->sitemaps;
    }

    public function allows(string $agent, string $path = '/'): bool
    {
        $rules = $this->rulesFor($agent);
        $best = null;
        foreach ($rules as $rule) {
            if ($rule['path'] === '') {
                continue; // "Disallow:" boş ise her şeye izin verir.
            }
            if (str_starts_with($path, rtrim($rule['path'], '*'))) {
                if ($best === null || strlen($rule['path']) > strlen($best['path']) || (strlen($rule['path']) === strlen($best['path']) && $rule['allow'])) {
                    $best = $rule;
                }
            }
        }

        return $best === null || $best['allow'];
    }

    /** @return array<int, array{allow: bool, path: string}> */
    private function rulesFor(string $agent): array
    {
        $agent = strtolower($agent);
        $specific = collect($this->groups)->filter(fn ($group) => in_array($agent, $group['agents'], true));
        $groups = $specific->isNotEmpty() ? $specific : collect($this->groups)->filter(fn ($group) => in_array('*', $group['agents'], true));

        return $groups->flatMap(fn ($group) => $group['rules'])->values()->all();
    }

    private function parse(): void
    {
        $current = null;
        $lastWasAgent = false;
        foreach (preg_split('/\R/', $this->content) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'sitemap') {
                $this->sitemaps[] = $value;
                continue;
            }
            if ($key === 'user-agent') {
                if (! $lastWasAgent || $current === null) {
                    $this->groups[] = ['agents' => [], 'rules' => []];
                    $current = array_key_last($this->groups);
                }
                $this->groups[$current]['agents'][] = strtolower($value);
                $lastWasAgent = true;
                continue;
            }
            if (in_array($key, ['allow', 'disallow'], true) && $current !== null) {
                $this->groups[$current]['rules'][] = ['allow' => $key === 'allow', 'path' => $value];
            }
            $lastWasAgent = false;
        }
    }
}
