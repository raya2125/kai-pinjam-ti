<?php

function kai_logo_svg(int $height = 22, string $variant = 'dark'): string
{
    $width = (int)round($height * 2.35);
    $letterColor = $variant === 'light' ? '#1E2B7B' : '#EEF0F5';
    $ribbonCut = $variant === 'light' ? '#FFFFFF' : '#0B0D12';
    $accent = '#F0642B';
    return <<<SVG
<svg width="{$width}" height="{$height}" viewBox="0 0 118 50" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Logo PT KAI">
  <path d="M8 6H23V21.5L36.5 6H53.5L35.2 24.8L52.5 44H35.5L23 28.8V44H8V6Z" transform="skewX(-10)" fill="{$letterColor}"/>
  <path d="M58.5 6H74.5L88 44H73.2L70.6 35.8H59.4L56.8 44H42.5L58.5 6ZM62.2 25.5H68.8L65.5 14.5L62.2 25.5Z" transform="skewX(-10)" fill="{$accent}"/>
  <path d="M92.5 6H107.5V44H92.5V6Z" transform="skewX(-10)" fill="{$letterColor}"/>
  <path d="M35 42C56 29 79 20 109 14C81 24 58 34 39 45.5L35 42Z" fill="{$ribbonCut}"/>
  <path d="M37 43C57 31 80 21.5 109 15" stroke="{$accent}" stroke-width="1.5" stroke-linecap="round"/>
</svg>
SVG;
}

function ui_icon(string $name, string $cls = 'ico'): string
{
    $a = 'class="' . e($cls) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    switch ($name) {
        case 'home':
            return "<svg {$a}><path d=\"M3 9.5 12 3l9 6.5V20a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 20V9.5Z\"/><path d=\"M9 21.5V13h6v8.5\"/></svg>";
        case 'grid':
            return "<svg {$a}><rect x=\"3\" y=\"3\" width=\"7\" height=\"7\" rx=\"1.5\"/><rect x=\"14\" y=\"3\" width=\"7\" height=\"7\" rx=\"1.5\"/><rect x=\"3\" y=\"14\" width=\"7\" height=\"7\" rx=\"1.5\"/><rect x=\"14\" y=\"14\" width=\"7\" height=\"7\" rx=\"1.5\"/></svg>";
        case 'plus':
            return "<svg {$a}><path d=\"M12 5v14M5 12h14\"/></svg>";
        case 'plus-circle':
            return "<svg {$a}><circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M12 8v8M8 12h8\"/></svg>";
        case 'clipboard':
            return "<svg {$a}><rect x=\"5\" y=\"4\" width=\"14\" height=\"17\" rx=\"2\"/><path d=\"M9 4V3h6v1M9 10h6M9 14h6M9 18h4\"/></svg>";
        case 'laptop':
            return "<svg {$a}><rect x=\"3\" y=\"4\" width=\"18\" height=\"12\" rx=\"2\"/><path d=\"M2 20h20\"/></svg>";
        case 'projector':
            return "<svg {$a}><rect x=\"2\" y=\"8\" width=\"20\" height=\"9\" rx=\"2\"/><circle cx=\"16\" cy=\"12.5\" r=\"2\"/><path d=\"M6 12.5h4M5 17v2M19 17v2\"/></svg>";
        case 'wifi':
            return "<svg {$a}><path d=\"M5 12.55a11 11 0 0 1 14.08 0\"/><path d=\"M8.53 16.11a6 6 0 0 1 6.95 0\"/><circle cx=\"12\" cy=\"19.5\" r=\"1\" fill=\"currentColor\"/></svg>";
        case 'cable':
            return "<svg {$a}><path d=\"M4 17V7a2 2 0 0 1 2-2h3v4H6\"/><path d=\"M20 7v10a2 2 0 0 1-2 2h-3v-4h3\"/><path d=\"M9 12h6\"/></svg>";
        case 'scan':
            return "<svg {$a}><path d=\"M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2\"/><path d=\"M4 12h16\"/></svg>";
        case 'tablet':
            return "<svg {$a}><rect x=\"5\" y=\"2\" width=\"14\" height=\"20\" rx=\"2\"/><path d=\"M12 18h.01\"/></svg>";
        case 'camera':
            return "<svg {$a}><path d=\"M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z\"/><circle cx=\"12\" cy=\"13\" r=\"4\"/></svg>";
        case 'box':
            return "<svg {$a}><path d=\"M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z\"/><path d=\"M3.27 6.96 12 12.01l8.73-5.05M12 22.08V12\"/></svg>";
        case 'search':
            return "<svg {$a}><circle cx=\"11\" cy=\"11\" r=\"7\"/><path d=\"m20 20-3.5-3.5\"/></svg>";
        case 'pin':
            return "<svg {$a}><path d=\"M12 22s7-5.5 7-12a7 7 0 1 0-14 0c0 6.5 7 12 7 12Z\"/><circle cx=\"12\" cy=\"10\" r=\"2.5\"/></svg>";
        case 'pdf':
            return "<svg {$a}><path d=\"M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z\"/><path d=\"M14 2v6h6M9 15h6M9 11h3\"/></svg>";
        case 'logout':
            return "<svg {$a}><path d=\"M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4\"/><path d=\"m16 17 5-5-5-5M21 12H9\"/></svg>";
        case 'mail':
            return "<svg {$a}><rect x=\"3\" y=\"5\" width=\"18\" height=\"14\" rx=\"2\"/><path d=\"m4 7 8 6 8-6\"/></svg>";
        case 'lock':
            return "<svg {$a}><rect x=\"4\" y=\"11\" width=\"16\" height=\"10\" rx=\"2\"/><path d=\"M8 11V7a4 4 0 0 1 8 0v4\"/></svg>";
        case 'eye':
            return "<svg {$a}><path d=\"M2 12s3.8-7 10-7 10 7 10 7-3.8 7-10 7-10-7-10-7Z\"/><circle cx=\"12\" cy=\"12\" r=\"3\"/></svg>";
        case 'arrow-right':
            return "<svg {$a}><path d=\"M5 12h14M13 5l7 7-7 7\"/></svg>";
        case 'trash':
            return "<svg {$a}><path d=\"M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6\"/></svg>";
        case 'menu':
            return "<svg {$a}><path d=\"M4 7h16M4 12h16M4 17h16\"/></svg>";
        case 'edit':
            return "<svg {$a}><path d=\"M12 20h9\"/><path d=\"M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z\"/></svg>";
        case 'download':
            return "<svg {$a}><path d=\"M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4\"/><path d=\"m7 10 5 5 5-5M12 15V3\"/></svg>";
        case 'command':
            return "<svg {$a}><path d=\"M18 3a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3H6a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3V6a3 3 0 0 0-3-3 3 3 0 0 0-3 3 3 3 0 0 0 3 3h12a3 3 0 0 0 3-3 3 3 0 0 0-3-3Z\"/></svg>";
        case 'swap':
            return "<svg {$a}><path d=\"m16 3 4 4-4 4M20 7H4M8 21l-4-4 4-4M4 17h16\"/></svg>";
        case 'check':
            return "<svg {$a}><path d=\"M20 6 9 17l-5-5\"/></svg>";
        case 'x':
            return "<svg {$a}><path d=\"M18 6 6 18M6 6l12 12\"/></svg>";
        case 'info':
            return "<svg {$a}><circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M12 16v-4M12 8h.01\"/></svg>";
        case 'clock':
            return "<svg {$a}><circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M12 7v5l3 2\"/></svg>";
        case 'calendar':
            return "<svg {$a}><rect x=\"3\" y=\"4\" width=\"18\" height=\"17\" rx=\"2\"/><path d=\"M16 2v4M8 2v4M3 10h18\"/></svg>";
        case 'filter':
            return "<svg {$a}><path d=\"M3 5h18l-7 8v5l-4 2v-7L3 5Z\"/></svg>";
        case 'printer':
            return "<svg {$a}><path d=\"M6 9V3h12v6\"/><path d=\"M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2\"/><rect x=\"6\" y=\"14\" width=\"12\" height=\"7\" rx=\"1\"/></svg>";
        case 'alert':
            return "<svg {$a}><circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M12 8v4M12 16h.01\"/></svg>";
        default:
            return "<svg {$a}><circle cx=\"12\" cy=\"12\" r=\"9\"/></svg>";
    }
}

function category_icon_key(string $category): string
{
    $c = strtolower(trim($category));
    if (strpos($c, 'laptop') !== false) return 'laptop';
    if (strpos($c, 'proyektor') !== false) return 'projector';
    if (strpos($c, 'jaringan') !== false || strpos($c, 'modem') !== false || strpos($c, 'switch') !== false) return 'wifi';
    if (strpos($c, 'scanner') !== false) return 'scan';
    if (strpos($c, 'tablet') !== false) return 'tablet';
    if (strpos($c, 'multimedia') !== false || strpos($c, 'kamera') !== false) return 'camera';
    if (strpos($c, 'aksesoris') !== false || strpos($c, 'kabel') !== false) return 'cable';
    return 'box';
}
