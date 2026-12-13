<?php

namespace Tests\Support;

use DOMDocument;
use DOMXPath;

/** Rendered page content only, excluding the shared site navigation. */
final class ReportInventory
{
    public static function snapshot(array $pages, bool $dashboard = false): array
    {
        $items = [];
        foreach ($pages as $html) {
            $doc = new DOMDocument;
            @$doc->loadHTML('<?xml encoding="utf-8" ?>'.$html);
            $xpath = new DOMXPath($doc);
            $selectors = $dashboard ? [
                '//div[contains(concat(" ",@class," ")," admin-stat ")]',
                '//section[@aria-labelledby="admin-experiments-heading"]',
                '//div[@class="admin-attention-grid"]',
                '//div[@class="sh-grid"]/a',
            ] : [
                '//div[@class="ga-grid"]/section',
                '//section[@id="by-language"]',
                '//div[@class="admin-stats"]',
                '//table[not(contains(@class,"language-table") or contains(@class,"ga-campaign-table"))]',
                '//p[a[contains(@href,"payments/gifts")]]',
                '//p[contains(text(),"days ending")]',
                '//p[contains(text(),"complete days. Previous")]',
                '//select[@id="analytics-days"]',
                '//form[select[@id="analytics-days"]]/button[not(@name)]',
            ];
            foreach ($selectors as $selector) {
                foreach ($xpath->query($selector) as $node) {
                    $value = preg_replace('/\s+/u', ' ', trim($node->textContent));
                    // Only the requested Google cache interval changed in this explanatory sentence.
                    $value = str_replace('refresh every 6 hours', 'refresh every 15 minutes', $value);
                    $detail = [];
                    foreach ($xpath->query('descendant-or-self::*/@href|.//@title|.//@value|.//@datetime|.//@style|.//option[@selected]|.//td/@class', $node) as $attr) {
                        $detail[] = str_replace('http://localhost/', '/', $attr->nodeValue);
                    }
                    if ($node->nodeName === 'select') {
                        $form = $node->parentNode;
                        $detail[] = $form->getAttribute('method');
                        $detail[] = parse_url($form->getAttribute('action'), PHP_URL_PATH);
                    }
                    $items[$selector][] = hash('sha256', json_encode([$value, $detail], JSON_THROW_ON_ERROR));
                }
            }
        }
        foreach ($items as &$values) {
            $values = array_values(array_unique($values));
            sort($values);
        }
        ksort($items);

        return $items;
    }
}
