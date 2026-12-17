<?php

namespace App\Services\Greetings;

use Carbon\CarbonImmutable;

/** Bugünün ve yaklaşan günlerin özel gün kayıtlarını döndürür. */
class SpecialDays
{
    /**
     * @return array<int, array{key:string,date:string,type:string,name:string,time:string,title:string,subtitle:string,message:string}>
     */
    public function on(CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $items = [];

        // Cuma mesajı bir gün önce, Perşembe akşamı (cuma gecesi) paylaşılır; video ve metin Cuma tarihini taşır.
        if ($day->isThursday()) {
            $friday = $day->addDay();
            $items[] = $this->make('cuma', $friday->toDateString(), 'Cuma', (string) config('special_days.friday_time', '18:00'), $friday);
        }
        foreach ((array) config('special_days.religious', []) as $row) {
            if (($row['date'] ?? null) === $date) {
                $items[] = $this->make($row['type'], $date, $row['name'], $row['time'] ?? '08:00', $day);
            }
        }
        foreach ((array) config('special_days.national', []) as $row) {
            if (($row['md'] ?? null) === $day->format('m-d')) {
                $items[] = $this->make('resmi', $date, $row['name'], $row['time'] ?? '12:00', $day);
            }
        }

        return $items;
    }

    public function upcoming(int $days = 60): array
    {
        $today = CarbonImmutable::now('Europe/Istanbul')->startOfDay();
        $out = [];
        for ($i = 0; $i <= $days; $i++) {
            foreach ($this->on($today->addDays($i)) as $item) {
                if ($item['type'] !== 'cuma' || $i < 8) {
                    $out[] = $item;
                }
            }
        }

        return $out;
    }

    public function lastConfiguredReligiousDate(): ?string
    {
        return collect((array) config('special_days.religious', []))->pluck('date')->max();
    }

    private function make(string $type, string $date, string $name, string $time, CarbonImmutable $day): array
    {
        $messages = array_values((array) config('special_days.messages.'.$type, ['']));
        $message = $messages[($day->weekOfYear + $day->year) % max(1, count($messages))] ?? '';
        [$title, $subtitle] = match ($type) {
            'cuma' => ['Hayırlı Cumalar', $day->locale('tr')->translatedFormat('d F Y')],
            'kandil' => [$name === 'Kadir Gecesi' ? 'Kadir Geceniz Mübarek Olsun' : $name.'niz Mübarek Olsun', $day->locale('tr')->translatedFormat('d F Y')],
            'ramazan' => ['Hayırlı Ramazanlar', 'Ramazan-ı Şerifiniz mübarek olsun'],
            'ramazan_bayrami' => ['Ramazan Bayramınız Mübarek Olsun', $day->locale('tr')->translatedFormat('d F Y')],
            'kurban_bayrami' => ['Kurban Bayramınız Mübarek Olsun', $day->locale('tr')->translatedFormat('d F Y')],
            default => [$name, 'Kutlu olsun'],
        };

        return ['key' => $type.':'.$date.':'.md5($name), 'date' => $date, 'type' => $type, 'name' => $name, 'time' => $time,
            'title' => $title, 'subtitle' => $subtitle, 'message' => $message];
    }
}
