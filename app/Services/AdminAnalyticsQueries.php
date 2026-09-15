<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class AdminAnalyticsQueries
{
    public const EVENTS = ['account_created', 'song_generation_started', 'song_generation_succeeded', 'song_generation_failed', 'bed_generation_started', 'bed_generation_succeeded', 'bed_generation_failed', 'cover_generation_succeeded', 'cover_generation_failed', 'reel_generation_succeeded', 'reel_generation_failed', 'credit_purchase_completed', 'clip_published_public'];

    public const PAGES = ['Home', 'Login', 'Register', 'Create', 'My clips', 'Studio', 'Public clips', 'Other pages'];

    public function build(int $days, string $end): array
    {
        $end = CarbonImmutable::parse($end)->utc();
        $to = $end->format('Y-m-d\TH:i:s\Z');
        $from = $end->subDays($days)->format('Y-m-d\TH:i:s\Z');
        $previous = $end->subDays($days * 2)->format('Y-m-d\TH:i:s\Z');
        $range = "timestamp >= toDateTime('$from') AND timestamp < toDateTime('$to')";
        $both = "timestamp >= toDateTime('$previous') AND timestamp < toDateTime('$to')";
        $period = "if(timestamp >= toDateTime('$from'), 'current', 'previous')";
        $events = "'".implode("','", self::EVENTS)."'";
        $server = "properties.event_source = 'server' AND event IN ($events)";

        return [
            'metrics' => "SELECT $period AS period, event, count() AS total, coalesce(sumIf(toIntOrZero(toString(properties.amount_cents)), event = 'credit_purchase_completed' AND properties.currency = 'USD'), 0) AS cents, coalesce(sumIf(toIntOrZero(toString(properties.credits_purchased)), event = 'credit_purchase_completed'), 0) AS credits FROM events WHERE $both AND $server GROUP BY period, event LIMIT 26",
            'traffic' => "SELECT 'audience' AS kind, $period AS label, uniqExact(person_id) AS active_users, uniqExactIf(person_id, event = '\$pageview' AND properties.platform = 'web') AS visitors, countIf(event = '\$pageview' AND properties.platform = 'web') AS pageviews FROM events WHERE $both AND (event = '\$pageview' OR ($server)) GROUP BY label UNION ALL SELECT 'page' AS kind, multiIf(properties.\$pathname = '/', 'Home', properties.\$pathname = '/login', 'Login', properties.\$pathname = '/register', 'Register', properties.\$pathname = '/create', 'Create', properties.\$pathname = '/dashboard', 'My clips', properties.\$pathname LIKE '/studio/%', 'Studio', properties.\$pathname LIKE '/player/%', 'Public clips', 'Other pages') AS label, count() AS total, 0 AS visitors, 0 AS pageviews FROM events WHERE $range AND event = '\$pageview' AND properties.platform = 'web' GROUP BY label LIMIT 10",
            'breakdown' => "SELECT 'language' AS kind, if(properties.language IN ('ps','fa','prs','ur','ar','hi','en'), toString(properties.language), 'other') AS label, count() AS total FROM events WHERE $range AND properties.event_source = 'server' AND event IN ('song_generation_succeeded','bed_generation_succeeded') GROUP BY label UNION ALL SELECT 'platform' AS kind, if(properties.platform IN ('web','android','ios'), toString(properties.platform), 'other') AS label, uniqExact(person_id) AS total FROM events WHERE $range AND (event = '\$pageview' OR ($server)) GROUP BY label LIMIT 12",
            'funnel' => "WITH bounded AS (SELECT person_id, event, timestamp FROM events WHERE $range AND properties.event_source = 'server' AND event IN ('account_created','song_generation_succeeded','credit_purchase_completed')), accounts AS (SELECT person_id, min(timestamp) AS registered FROM bounded WHERE event = 'account_created' GROUP BY person_id), songs AS (SELECT e.person_id AS person_id, min(e.timestamp) AS succeeded FROM bounded e INNER JOIN accounts a ON e.person_id = a.person_id WHERE e.event = 'song_generation_succeeded' AND e.timestamp >= a.registered GROUP BY e.person_id), purchases AS (SELECT e.person_id AS person_id FROM bounded e INNER JOIN songs s ON e.person_id = s.person_id WHERE e.event = 'credit_purchase_completed' AND e.timestamp >= s.succeeded GROUP BY e.person_id) SELECT 'account' AS step, count() AS total FROM accounts UNION ALL SELECT 'song' AS step, count() AS total FROM songs UNION ALL SELECT 'purchase' AS step, count() AS total FROM purchases LIMIT 3",
        ];
    }
}
