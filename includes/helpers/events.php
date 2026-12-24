<?php
// Event queries: soft delete, publish status, categories and ordering.

/* ===================== EVENTS: soft delete, publish lock, categories ===================== */
/* SQL pieces used in every event query.  "Live" = not deleted.  "Public" = live AND published. */
const SQL_EVENT_PUBLIC = "e.deleted_at IS NULL AND e.status = 'Published'";

/** All category names for the check boxes (A to Z). */
function event_categories(): array {
    return array_column(db_all('SELECT name FROM event_categories ORDER BY name'), 'name');
}
/** "Workshop, Career" -> ['Workshop','Career'] */
function split_categories(string $c): array {
    return array_values(array_filter(array_map('trim', explode(',', $c)), fn($x) => $x !== ''));
}
/** Clean a category name typed by the admin (letters, numbers, spaces and a few symbols; no commas). */
function clean_category(string $c): string {
    $c = trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', $c)));
    return mb_substr($c, 0, 40);
}
/** Small pills, one per category. */
function category_pills(string $c): string {
    $o = '';
    foreach (split_categories($c) as $x) {
        $o .= '<span class="pill">' . e($x) . '</span> ';
    }
    return trim($o);
}

/** ORDER BY for event lists: today and upcoming first (soonest at the top), completed events at the bottom (most recent first). */
const SQL_EVENT_ORDER_SMART = 'ORDER BY (COALESCE(e.end_date, e.event_date) < CURDATE()) ASC,
                                        CASE WHEN COALESCE(e.end_date, e.event_date) >= CURDATE() THEN e.event_date END ASC,
                                        CASE WHEN COALESCE(e.end_date, e.event_date) <  CURDATE() THEN COALESCE(e.end_date, e.event_date) END DESC,
                                        e.start_time ASC, e.id ASC';
