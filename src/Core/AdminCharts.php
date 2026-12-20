<?php
namespace App\Core;

/**
 * Rendu HTML/SVG des graphiques de /admin/statistiques — sans dépendance externe. Le SVG est
 * produit côté serveur ; public/js/admin-charts.js ajoute le survol (réticule + infobulle, aussi au
 * clavier). Chaque graphique a une vue « tableau » (<details>) : l'infobulle ne conditionne jamais
 * l'accès à une valeur. Couleurs : variables --viz-* (admin.css), jamais de texte coloré par la série.
 */
class AdminCharts
{
    // Deux gabarits : demi-largeur (grille à 2 colonnes) et pleine largeur ('wide') — le SVG est
    // mis à l'échelle de son conteneur, donc la taille du texte reste proche de 1:1 dans les deux cas.
    private const W = 560;
    private const H = 220;
    private const W_WIDE = 1120;
    private const H_WIDE = 250;
    private const ML = 46, MR = 14, MT = 12, MB = 26;

    // ── Formats ────────────────────────────────────────────────

    public static function fmt(float|int|string|null $v, string $kind = 'int'): string
    {
        if ($v === null) return '—';
        if ($kind === 'text') return (string)$v;
        $n = fn(float $x, int $d = 0) => number_format($x, $d, ',', "\u{202F}");
        switch ($kind) {
            case 'dec': return $n((float)$v, 1);
            case 'pct': return $n((float)$v) . ' %';
            case 'pct1': return $n((float)$v, 1) . ' %';
            case 'eur': return $n($v / 100, ((int)$v % 100) ? 2 : 0) . ' €';
            case 'eur_units': return $n((float)$v, 0) . ' €';
            case 'bytes': return PlatformHealth::formatBytes((int)$v);
            case 'bytes_day': return PlatformHealth::formatBytes((int)$v) . '/j';
            case 'days':
                if ($v < 0) return '—';
                return $v > 730 ? '> 2 ans' : $n((float)$v) . ' j';
            case 'minutes':
                if ($v <= 0) return '—';
                if ($v < 90) return $n((float)$v) . ' min';
                if ($v < 60 * 48) return $n($v / 60, 1) . ' h';
                return $n($v / 1440, 1) . ' j';
            case 'minutes_ago': return $v < 0 ? '—' : ($v < 90 ? $n((float)$v) . ' min' : $n($v / 60, 1) . ' h');
            default: return $n((float)$v);
        }
    }

    /** Date de série → libellé court d'axe. */
    private static function xLabel(string $iso, string $bucket): string
    {
        $t = strtotime($iso);
        $m = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        return $bucket === 'month' ? $m[(int)date('n', $t) - 1] . ' ' . date('y', $t) : date('j', $t) . ' ' . $m[(int)date('n', $t) - 1];
    }

    private static function niceMax(float $max): float
    {
        if ($max <= 0) return 4;
        $exp = floor(log10($max));
        $f = $max / (10 ** $exp);
        $nice = $f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 4 ? 4 : ($f <= 5 ? 5 : 10)));
        return $nice * (10 ** $exp);
    }

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    // ── Cartes de chiffres ─────────────────────────────────────

    /** @param list<array> $kpis voir AdminStats::kpi() */
    public static function kpiGrid(array $kpis): string
    {
        $out = '<div class="viz-kpis">';
        foreach ($kpis as $k) {
            $delta = '';
            if (($k['delta'] ?? null) !== null) {
                $up = $k['delta'] >= 0;
                $good = $k['delta'] == 0 ? null : ($up === ($k['up_good'] ?? true));
                $cls = $good === null ? 'viz-delta-flat' : ($good ? 'viz-delta-good' : 'viz-delta-bad');
                $arrow = $k['delta'] == 0 ? '＝' : ($up ? '▲' : '▼');
                $delta = '<span class="viz-delta ' . $cls . '" title="Période précédente : ' . self::h(self::fmt($k['prev'], $k['fmt'])) . '">'
                    . $arrow . ' ' . self::h(number_format(abs($k['delta']), 1, ',', '') . ' %') . '</span>';
            }
            $out .= '<div class="viz-kpi"><div class="viz-kpi-label">' . self::h($k['label']) . '</div>'
                . '<div class="viz-kpi-value">' . self::h(self::fmt($k['value'], $k['fmt'])) . '</div>'
                . '<div class="viz-kpi-foot">' . $delta . ($k['hint'] ? '<span class="viz-hint">' . self::h($k['hint']) . '</span>' : '') . '</div></div>';
        }
        return $out . '</div>';
    }

    // ── Séries temporelles ─────────────────────────────────────

    /**
     * @param list<string> $labels dates ISO (jour ou 1er du mois)
     * @param list<array{name:string,values:list<float|int>,slot?:int,fmt?:string,dashed?:bool,critical?:bool}> $series
     * @param array{type?:string,stack?:bool,bucket?:string,fmt?:string,area?:bool,note?:string,wide?:bool} $o
     */
    public static function timeSeries(string $id, string $title, array $labels, array $series, array $o = []): string
    {
        $type = $o['type'] ?? 'line';
        $stack = !empty($o['stack']);
        $bucket = $o['bucket'] ?? 'day';
        $fmt = $o['fmt'] ?? 'int';
        $n = count($labels);
        $W = !empty($o['wide']) ? self::W_WIDE : self::W; $H = !empty($o['wide']) ? self::H_WIDE : self::H;
        $pw = $W - self::ML - self::MR; $ph = $H - self::MT - self::MB;

        if ($n < 1) return self::empty($title, $o['note'] ?? 'Pas encore de données.');

        // Échelle Y
        $max = 0.0;
        if ($type === 'column' && $stack) {
            for ($i = 0; $i < $n; $i++) { $t = 0; foreach ($series as $s) $t += $s['values'][$i] ?? 0; $max = max($max, $t); }
        } else {
            foreach ($series as $s) $max = max($max, ...($s['values'] ?: [0]));
        }
        $ymax = self::niceMax($max);
        // Comptages : jamais de graduation fractionnaire (0,25 / 0,5…) — au moins 4 unités sur l'axe.
        if (in_array($fmt, ['int', 'pct'], true) && $ymax < 4) $ymax = 4;
        $x = fn(int $i) => self::ML + ($type === 'column' ? ($i + .5) * $pw / $n : ($n > 1 ? $i * $pw / ($n - 1) : $pw / 2));
        $y = fn(float $v) => self::MT + $ph - ($ymax > 0 ? $v / $ymax * $ph : 0);

        $svg = '<svg class="viz-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . self::h($title) . '" tabindex="0">';
        // Grille + axe Y (4 intervalles)
        for ($g = 0; $g <= 4; $g++) {
            $v = $ymax * $g / 4; $gy = $y($v);
            $svg .= '<line class="viz-gl' . ($g === 0 ? ' viz-base' : '') . '" x1="' . self::ML . '" x2="' . ($W - self::MR) . '" y1="' . round($gy, 1) . '" y2="' . round($gy, 1) . '"/>';
            $svg .= '<text class="viz-tick" x="' . (self::ML - 6) . '" y="' . round($gy + 3.5, 1) . '" text-anchor="end">' . self::h(self::tickLabel($v, $fmt)) . '</text>';
        }
        // Axe X : au plus 6 repères
        $step = max(1, (int)ceil($n / 6));
        for ($i = 0; $i < $n; $i += $step) {
            $svg .= '<text class="viz-tick" x="' . round($x($i), 1) . '" y="' . ($H - 8) . '" text-anchor="middle">' . self::h(self::xLabel($labels[$i], $bucket)) . '</text>';
        }

        if ($type === 'column') {
            $band = $pw / $n; $bw = min(24, max(2, $band * .7));
            $acc = array_fill(0, $n, 0.0);
            foreach ($series as $si => $s) {
                $col = !empty($s['critical']) ? 'var(--viz-critical)' : 'var(--viz-' . ($s['slot'] ?? $si + 1) . ')';
                for ($i = 0; $i < $n; $i++) {
                    $v = (float)($s['values'][$i] ?? 0);
                    if ($v <= 0) continue;
                    $base = $stack ? $acc[$i] : 0.0;
                    $y1 = $y($base + $v); $y0 = $y($base) - ($stack && $base > 0 ? 2 : 0); // 2px de surface entre segments
                    $bx = $x($i) - $bw / 2; $hgt = max(1, $y0 - $y1);
                    $rad = min(4, $hgt, $bw / 2);
                    $isTop = !$stack || $si === count($series) - 1 || self::topOfStack($series, $i, $si);
                    $svg .= $isTop
                        ? '<path class="viz-mark" fill="' . $col . '" d="M' . round($bx, 1) . ' ' . round($y0, 1) . 'V' . round($y1 + $rad, 1) . 'Q' . round($bx, 1) . ' ' . round($y1, 1) . ' ' . round($bx + $rad, 1) . ' ' . round($y1, 1) . 'H' . round($bx + $bw - $rad, 1) . 'Q' . round($bx + $bw, 1) . ' ' . round($y1, 1) . ' ' . round($bx + $bw, 1) . ' ' . round($y1 + $rad, 1) . 'V' . round($y0, 1) . 'Z"/>'
                        : '<rect class="viz-mark" fill="' . $col . '" x="' . round($bx, 1) . '" y="' . round($y1, 1) . '" width="' . round($bw, 1) . '" height="' . round($hgt, 1) . '"/>';
                    if ($stack) $acc[$i] += $v;
                }
            }
        } else {
            foreach ($series as $si => $s) {
                $col = 'var(--viz-' . ($s['slot'] ?? $si + 1) . ')';
                $pts = [];
                foreach ($s['values'] as $i => $v) $pts[] = round($x($i), 1) . ' ' . round($y((float)$v), 1);
                if (!$pts) continue;
                if (($o['area'] ?? true) && $si === 0 && empty($s['dashed']) && $n > 1) {
                    $svg .= '<path class="viz-area" fill="' . $col . '" d="M' . $pts[0] . 'L' . implode('L', $pts) . 'L' . round($x($n - 1), 1) . ' ' . round($y(0), 1) . 'L' . round($x(0), 1) . ' ' . round($y(0), 1) . 'Z"/>';
                }
                $svg .= '<path class="viz-line' . (!empty($s['dashed']) ? ' viz-dashed' : '') . '" stroke="' . $col . '" fill="none" d="M' . implode('L', $pts) . '"/>';
                if (empty($s['dashed'])) {
                    $li = count($s['values']) - 1;
                    $svg .= '<circle class="viz-dot" r="4" fill="' . $col . '" cx="' . round($x($li), 1) . '" cy="' . round($y((float)$s['values'][$li]), 1) . '"/>';
                }
            }
        }
        $svg .= '<line class="viz-cross" id="' . $id . '-x" y1="' . self::MT . '" y2="' . ($H - self::MB) . '" x1="0" x2="0" style="display:none"/>';
        $svg .= '</svg>';

        // Légende (≥ 2 séries) : clés « trait » pour les lignes, « carré » pour les colonnes.
        $legend = '';
        if (count($series) > 1) {
            $legend = '<ul class="viz-legend">';
            foreach ($series as $si => $s) {
                $col = !empty($s['critical']) ? 'var(--viz-critical)' : 'var(--viz-' . ($s['slot'] ?? $si + 1) . ')';
                $legend .= '<li><span class="viz-key viz-key-' . ($type === 'column' ? 'box' : (!empty($s['dashed']) ? 'dash' : 'line')) . '" style="--k:' . $col . '"></span>' . self::h($s['name']) . '</li>';
            }
            $legend .= '</ul>';
        }

        $data = [
            'labels' => array_map(fn($l) => self::xLabel($l, $bucket), $labels),
            'plot' => ['ml' => self::ML, 'mr' => self::MR, 'w' => $W, 'col' => $type === 'column'],
            'series' => array_map(fn($s, $si) => [
                'name' => $s['name'], 'values' => array_map('floatval', $s['values']), 'fmt' => $s['fmt'] ?? $fmt,
                'color' => !empty($s['critical']) ? 'var(--viz-critical)' : 'var(--viz-' . ($s['slot'] ?? $si + 1) . ')',
            ], $series, array_keys($series)),
        ];

        return '<figure class="viz viz-ts" id="' . $id . '" data-viz="' . self::h(json_encode($data, JSON_UNESCAPED_UNICODE)) . '">'
            . '<figcaption class="viz-title">' . self::h($title) . '</figcaption>' . $legend
            . '<div class="viz-plot">' . $svg . '</div>'
            . (!array_filter(array_merge(...array_column($series, 'values'))) ? '<p class="viz-note">Aucune donnée sur la période.</p>' : '')
            . (!empty($o['note']) ? '<p class="viz-note">' . self::h($o['note']) . '</p>' : '')
            . self::tableView($labels, $series, $bucket, $fmt) . '</figure>';
    }

    private static function topOfStack(array $series, int $i, int $si): bool
    {
        for ($k = $si + 1; $k < count($series); $k++) if (($series[$k]['values'][$i] ?? 0) > 0) return false;
        return true;
    }

    private static function tickLabel(float $v, string $fmt): string
    {
        if ($fmt === 'bytes') return PlatformHealth::formatBytes((int)$v);
        if ($fmt === 'eur_units') return number_format($v, 0, ',', "\u{202F}") . ' €';
        if ($v >= 10000) return number_format($v / 1000, 0, ',', '') . ' k';
        return number_format($v, $v == floor($v) ? 0 : 1, ',', "\u{202F}");
    }

    private static function tableView(array $labels, array $series, string $bucket, string $fmt): string
    {
        $t = '<details class="viz-table"><summary>Voir les données</summary><div class="viz-table-wrap"><table class="admin-table"><thead><tr><th>' . ($bucket === 'month' ? 'Mois' : 'Jour') . '</th>';
        foreach ($series as $s) $t .= '<th>' . self::h($s['name']) . '</th>';
        $t .= '</tr></thead><tbody>';
        foreach ($labels as $i => $l) {
            $t .= '<tr><td>' . self::h(self::xLabel($l, $bucket)) . '</td>';
            foreach ($series as $s) $t .= '<td>' . self::h(self::fmt($s['values'][$i] ?? 0, $s['fmt'] ?? $fmt)) . '</td>';
            $t .= '</tr>';
        }
        return $t . '</tbody></table></div></details>';
    }

    // ── Barres horizontales (classement) ───────────────────────

    /** @param list<array{0:string,1:float|int,2?:string}> $items [libellé, valeur, détail optionnel] */
    public static function hbars(string $id, string $title, array $items, string $fmt = 'int', int $slot = 1, string $empty = 'Aucune donnée.', ?float $scaleMax = null): string
    {
        if (!$items) return self::empty($title, $empty);
        $max = $scaleMax ?? (max(array_map(fn($r) => (float)$r[1], $items)) ?: 1);
        $out = '<figure class="viz viz-hbars" id="' . $id . '"><figcaption class="viz-title">' . self::h($title) . '</figcaption><div class="viz-rows">';
        foreach ($items as $r) {
            $pct = max(0.5, (float)$r[1] / $max * 100);
            $tip = $r[0] . ' — ' . self::fmt($r[1], $fmt) . (!empty($r[2]) ? ' · ' . $r[2] : '');
            $out .= '<div class="viz-row" tabindex="0" data-tip="' . self::h($tip) . '"><span class="viz-row-label">' . self::h($r[0]) . '</span>'
                . '<span class="viz-track"><span class="viz-bar" style="width:' . round($pct, 1) . '%;--k:var(--viz-' . $slot . ')"></span></span>'
                . '<span class="viz-row-value">' . self::h(self::fmt($r[1], $fmt)) . '</span></div>';
        }
        return $out . '</div></figure>';
    }

    // ── Répartition d'un tout (barre segmentée fine + légende chiffrée) ──

    /** @param list<array{0:string,1:float|int}> $parts */
    public static function segmented(string $id, string $title, array $parts, string $fmt = 'int'): string
    {
        $parts = array_values(array_filter($parts, fn($p) => $p[1] > 0));
        if (!$parts) return self::empty($title, 'Aucune donnée.');
        // Au-delà de 8 parts : regroupement en « Autres » (jamais de teinte générée).
        if (count($parts) > 8) {
            $rest = array_slice($parts, 7);
            $parts = array_slice($parts, 0, 7);
            $parts[] = ['Autres', array_sum(array_column($rest, 1))];
        }
        $total = array_sum(array_column($parts, 1)) ?: 1;
        $bar = '<div class="viz-seg" role="img" aria-label="' . self::h($title) . '">';
        $legend = '<ul class="viz-legend viz-legend-list">';
        foreach ($parts as $i => $p) {
            $share = $p[1] / $total * 100;
            $tip = $p[0] . ' — ' . self::fmt($p[1], $fmt) . ' (' . number_format($share, 0) . ' %)';
            $bar .= '<span class="viz-seg-part" tabindex="0" data-tip="' . self::h($tip) . '" style="flex:' . round($share, 3) . ';--k:var(--viz-' . ($i + 1) . ')"></span>';
            $legend .= '<li><span class="viz-key viz-key-box" style="--k:var(--viz-' . ($i + 1) . ')"></span>' . self::h($p[0]) . ' <span class="viz-hint">' . self::h(self::fmt($p[1], $fmt)) . ' · ' . number_format($share, 0) . ' %</span></li>';
        }
        return '<figure class="viz viz-segment" id="' . $id . '"><figcaption class="viz-title">' . self::h($title) . '</figcaption>' . $bar . '</div>' . $legend . '</ul></figure>';
    }

    private static function empty(string $title, string $msg): string
    {
        return '<figure class="viz"><figcaption class="viz-title">' . self::h($title) . '</figcaption><p class="viz-empty">' . self::h($msg) . '</p></figure>';
    }

    /** Carte d'avertissement de données en cours de collecte. */
    public static function notice(string $text): string
    {
        return '<div class="admin-banner admin-banner-info" role="note">' . AdminUi::icon('info', 16) . ' ' . self::h($text) . '</div>';
    }
}
