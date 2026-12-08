<?php

namespace App\Services;

class AiMention
{
    public function matches(string $body): bool
    {
        preg_match_all('~(?:https?://|www\.)[^\s<>"\']+~iu', $body, $urls, PREG_OFFSET_CAPTURE);
        preg_match_all('/(?<![\\pL\\pN_.@\\/-])@teman-ut(?![\\pL\\pN_.-])/iu', $body, $mentions, PREG_OFFSET_CAPTURE);
        foreach ($mentions[0] as [$mention, $offset]) {
            $insideUrl = false;
            foreach ($urls[0] as [$url, $start]) {
                if ($offset >= $start && $offset + strlen($mention) <= $start + strlen($url)) {
                    $insideUrl = true;
                    break;
                }
            }
            if (! $insideUrl) {
                return true;
            }
        }

        return false;
    }
}
