<?php
namespace App\Support;

use App\Models\Event;

/** Export iCalendar (RFC 5545) d'un événement : ouvrable dans Google Agenda, Apple Calendrier, Outlook. */
class Ics
{
    public static function forEvent(Event $e): string
    {
        $fmt = fn ($d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $where = $e->type === 'online' ? ($e->online_link ?: 'En ligne') : trim(($e->location_name ?? '') . ($e->location_address ? ', ' . $e->location_address : ''));
        $desc = trim(($e->description ?? '') . "\n\n" . url('/events/' . $e->slug));
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Attasa Book//Evenements//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:event-' . $e->id . '@' . (parse_url(config('app.url'), PHP_URL_HOST) ?: 'attasa.local'),
            'DTSTAMP:' . $fmt(now()),
            'DTSTART:' . $fmt($e->starts_at),
            'DTEND:' . $fmt($e->endsAt()),
            'SUMMARY:' . self::esc($e->title),
            'DESCRIPTION:' . self::esc($desc),
        ];
        if ($where !== '') $lines[] = 'LOCATION:' . self::esc($where);
        if ($e->location_lat !== null && $e->location_lng !== null) $lines[] = 'GEO:' . (float) $e->location_lat . ';' . (float) $e->location_lng;
        $lines[] = 'URL:' . url('/events/' . $e->slug);
        $lines[] = 'STATUS:' . ($e->is_cancelled ? 'CANCELLED' : 'CONFIRMED');
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    private static function esc(string $s): string
    {
        return str_replace(["\\", ";", ",", "\r\n", "\n", "\r"], ["\\\\", "\\;", "\\,", "\\n", "\\n", "\\n"], $s);
    }

    /** Lignes de 75 octets maximum, suites préfixées d'une espace (sans couper un caractère UTF-8). */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) return $line;
        $out = ''; $cur = ''; $limit = 75;
        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if (strlen($cur) + strlen($ch) > $limit) { $out .= $cur . "\r\n "; $cur = ''; $limit = 74; }
            $cur .= $ch;
        }
        return $out . $cur;
    }
}
