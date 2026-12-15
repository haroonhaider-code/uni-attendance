<?php

namespace App\Support;

/**
 * LIKE search ke wildcard escape (Q7, security audit 2026-12-08).
 *
 * Kya karta hai: search text mein `%`, `_` aur `\` ko escape karta
 * hai, taake woh LIKE pattern mein wildcard na banein, sirf aam
 * harf rahein. `%` se search karne par poori list nahi khulti, aur
 * `_` kisi bhi ek harf se match nahi karta.
 *
 * Kya NAHI karta: yeh SQL injection rokne ka kaam nahi karta, woh
 * bound parameter karta hai. Yeh sirf wildcard ka matlab badalta
 * hai. Escape ke baghair bhi query safe rehti hai, bas galat
 * (zyada) rows milti hain.
 *
 * Istemal: `whereRaw()` ke saath `ESCAPE '\'` lazmi hai, kyunke
 * SQLite mein backslash khud se escape nahi hota, jabke
 * PostgreSQL mein hota hai. ESCAPE likhne se dono DB par ek
 * jaisa result milta hai.
 *
 * Team 3 review 2026-12-15: column aur pattern DONO par LOWER()
 * bhi lazmi hai - LOWER(name) LIKE LOWER(?). SQLite ka LIKE khud
 * case-insensitive hai lekin PostgreSQL ka LIKE case-sensitive
 * hai, is liye server par chhoti abc se search karne par bara
 * naam kabhi nahi milta tha jabke laptop par mil jata tha.
 * LOWER() dono taraf lagane se dono DB par ek jaisa result
 * milta hai. Yeh ILIKE NAHI hai, kyunke SQLite mein ILIKE
 * hota hi nahi.
 */
class LikeSearch
{
    /**
     * Search text ko LIKE-safe banao. Khali text waisa hi rehta hai.
     */
    public static function escape(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);
    }

    /**
     * Poora LIKE pattern banao: dono taraf `%` ke saath, andar ka
     * text escaped. Khali search par khali pattern nahi, `%` hi
     * banta hai, is liye caller khud check kare ke search khali to
     * nahi (controllers `when($search, ...)` se karte hain).
     */
    public static function pattern(string $value): string
    {
        return '%'.self::escape($value).'%';
    }
}
