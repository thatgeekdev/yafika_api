<?php

namespace App\Filament\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Tabelas e emblemas em HTML para os painéis (dashboards, vista de pedido, despacho),
 * com os estilos .yf-* de resources/views/filament/partials/yafika-styles.blade.php.
 *
 * Todo o texto é escapado; só o que vem como Htmlable (ex.: badge()) passa como HTML.
 */
final class HtmlTable
{
    /**
     * @param  list<array{label: string, num?: bool}>  $columns  num: alinha à direita (valores)
     * @param  list<list<string|int|Htmlable|null>>  $rows
     * @param  list<string|int|Htmlable|null>|null  $footer  linha de totais
     */
    public static function render(array $columns, array $rows, ?array $footer = null, string $empty = 'Sem dados.'): HtmlString
    {
        if ($rows === []) {
            return new HtmlString('<div class="yf-empty">'.e($empty).'</div>');
        }

        $head = '';

        foreach ($columns as $column) {
            $head .= '<th'.(($column['num'] ?? false) ? ' class="num"' : '').'>'.e($column['label']).'</th>';
        }

        $body = '';

        foreach ($rows as $row) {
            $body .= '<tr>'.self::cells($columns, $row).'</tr>';
        }

        $foot = $footer === null ? '' : '<tfoot><tr>'.self::cells($columns, $footer).'</tr></tfoot>';

        return new HtmlString('<div class="yf-table-wrap"><table class="yf-table"><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody>'.$foot.'</table></div>');
    }

    /** tone: ok, warn, bad, info ou vazio (cinzento). */
    public static function badge(string $text, string $tone = ''): HtmlString
    {
        return new HtmlString('<span class="yf-badge'.($tone !== '' ? ' yf-badge--'.e($tone) : '').'">'.e($text).'</span>');
    }

    /**
     * @param  list<array{label: string, num?: bool}>  $columns
     * @param  list<string|int|Htmlable|null>  $cells
     */
    private static function cells(array $columns, array $cells): string
    {
        $html = '';

        foreach ($cells as $i => $cell) {
            $value = $cell instanceof Htmlable ? $cell->toHtml() : e((string) ($cell ?? '—'));
            $html .= '<td'.(($columns[$i]['num'] ?? false) ? ' class="num"' : '').'>'.$value.'</td>';
        }

        return $html;
    }
}
