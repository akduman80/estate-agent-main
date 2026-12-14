<?php

namespace App\Console\Commands;

use App\Services\Greetings\GreetingPublisher;
use App\Services\Greetings\SpecialDays;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GreetingsRun extends Command
{
    protected $signature = 'greetings:run {--preview= : Bu tarihin (YYYY-AA-GG) videosunu sadece üretir, paylaşmaz} {--now= : Bu tarihin özel gününü şimdi paylaşır}';

    protected $description = 'Cuma, bayram ve kandil videolarını üretir; zamanı gelince WhatsApp/Instagram/Facebook\'ta paylaşır.';

    public function handle(GreetingPublisher $publisher, SpecialDays $days): int
    {
        if ($date = $this->option('preview')) {
            foreach ($days->on(CarbonImmutable::parse($date, 'Europe/Istanbul')) as $day) {
                $this->info($day['title'].': '.$publisher->preview($day));
            }

            return self::SUCCESS;
        }
        if ($date = $this->option('now')) {
            foreach ($days->on(CarbonImmutable::parse($date, 'Europe/Istanbul')) as $day) {
                $this->line(json_encode($publisher->publish($day), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            return self::SUCCESS;
        }
        if (! GreetingPublisher::settings()['enabled']) {
            return self::SUCCESS;
        }
        foreach ($publisher->runDue() as $key => $result) {
            $this->line($key.' '.json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }
}
