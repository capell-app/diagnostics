<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Visits;

/** Decides which paths may be written down. What could name a person or open something for its reader never is. */
final class VisitedAddress
{
    private const int LONGEST = 500;

    /** What follows one of these is meant for one person. */
    private const string PERSONAL_LINK = '~/(?:tokens?|resets?|[^/]*(?:passwor[dt]|kennwort|zur(?:ü|ue)cksetzen|recover)[^/]*|verif[^/]*|confirm[^/]*|best(?:ä|ae)tig[^/]*|activat[^/]*|aktivier[^/]*|freischalt[^/]*|(?:un)?subscribe|(?:double-)?opt-?(?:in|out)|abmeld[^/]*|abbestell[^/]*|austrag[^/]*|invit[^/]*|einladung(?:en)?|magic-?links?|previews?|vorschau|signed|shared?|freigaben?|teilen|vouchers?|coupons?|redeem|gutscheine?|einl(?:ö|oe)sen|[a-z]|go|links?)/[^/]~iu';

    /** What scanners ask every site for, and files a page or browser asks for by itself. */
    private const string NOT_A_LOST_PAGE = '~/\.|/(?:wp-[^/]*|wordpress|xmlrpc|phpmyadmin|pma|adminer|cgi-bin|vendor|node_modules|actuator|_ignition|_profiler|telescope|solr|boaform|hnap1|owa|ecp|autodiscover|administrator|apple-touch-icon[^/]*|favicon[^/]*)(?:/|$)|\.(?:php\d?|phtml|aspx?|ashx|jspx?|cgi|env|git|sql|sqlite|db|bak|old|orig|swp|save|zip|tar|t?gz|rar|7z|ini|log|ya?ml|toml|conf|config|sh|exe|dll|pem|key|css|js|mjs|map|json|xml|txt|woff2?|ttf)$~i';

    public static function isRecordable(string $path): bool
    {
        $decoded = self::decoded($path);

        if ($decoded === null || strlen($path) > self::LONGEST || ! mb_check_encoding($decoded, 'UTF-8') || preg_match('/[@\p{C}]/u', $decoded) !== 0) {
            return false;
        }

        if (preg_match(self::PERSONAL_LINK, $decoded) !== 0) {
            return false;
        }

        return ! array_any(explode('/', $decoded), self::looksLikeToken(...));
    }

    /** True for a missing address somebody may have linked to, not for one a scanner tries. */
    public static function isLostPage(string $path): bool
    {
        return preg_match(self::NOT_A_LOST_PAGE, rawurldecode($path)) === 0;
    }

    /** An address can be encoded more than once. Null when it never comes to an end. */
    private static function decoded(string $path): ?string
    {
        for ($times = 0; $times < 5; $times++) {
            $decoded = rawurldecode($path);

            if ($decoded === $path) {
                return $path;
            }

            $path = $decoded;
        }

        return null;
    }

    private static function looksLikeToken(string $segment): bool
    {
        // A number this long belongs to an order, a customer or a telephone.
        if (preg_match('/\d{9,}/', $segment) === 1 || preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-/i', $segment) === 1) {
            return true;
        }

        if (strlen($segment) >= 20 && preg_match('/[a-z]/', $segment) === 1 && preg_match('/[A-Z]/', $segment) === 1 && preg_match('/\d/', $segment) === 1) {
            return true;
        }

        foreach (preg_split('/[-_.~]+/', $segment) ?: [] as $word) {
            // Short codes: letters on both sides of a number, or capitals and numbers only.
            if (strlen($word) >= 6 && (preg_match('/[a-z]\d+[a-z]/i', $word) === 1 || preg_match('/^(?=.*\d)(?=.*[A-Z])[A-Z\d]+$/', $word) === 1)) {
                return true;
            }

            $mixed = preg_match('/\d/', $word) === 1 && preg_match('/[a-z]/i', $word) === 1;

            if (($mixed && strlen($word) >= 12) || (strlen($word) >= 20 && preg_match('/[a-z][A-Z]+[a-z]*[A-Z]/', $word) === 1) || strlen($word) > 60) {
                return true;
            }
        }

        return false;
    }
}
