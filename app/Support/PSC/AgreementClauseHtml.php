<?php

namespace App\Support\PSC;

use DOMDocument;
use DOMNode;

class AgreementClauseHtml
{
    private const TAGS = ['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 'a', 'ol', 'ul', 'li'];

    public static function clean(string $html): string
    {
        $document = new DOMDocument;
        $document->loadHTML('<!doctype html><meta charset="UTF-8"><body>'.$html.'</body>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return trim(self::children($document->getElementsByTagName('body')->item(0)));
    }

    private static function children(?DOMNode $parent): string
    {
        $html = '';
        foreach ($parent?->childNodes ?? [] as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $html .= e($node->nodeValue);
                continue;
            }
            if ($node->nodeType !== XML_ELEMENT_NODE || in_array($node->nodeName, ['script', 'style', 'template'], true)) {
                continue;
            }
            $tag = $node->nodeName;
            $content = self::children($node);
            if (! in_array($tag, self::TAGS, true)) {
                $html .= $content;
            } elseif ($tag === 'br') {
                $html .= '<br>';
            } elseif ($tag === 'a') {
                $url = trim($node->getAttribute('href'));
                $safeUrl = filter_var($url, FILTER_VALIDATE_URL)
                    && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true);
                $html .= $safeUrl ? '<a href="'.e($url).'">'.$content.'</a>' : $content;
            } else {
                $html .= '<'.$tag.'>'.$content.'</'.$tag.'>';
            }
        }

        return $html;
    }
}
