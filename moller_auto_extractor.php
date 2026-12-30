<?php
declare(strict_types=1);

/*
 * Moller Auto listing extractor
 * Save as index.php and run on a PHP 8+ server with cURL and DOM enabled.
 */

function fetchPage(string $url): string {
    $parts = parse_url($url);
    if (!$parts || !in_array(strtolower($parts['host'] ?? ''), ['mollerauto.lv', 'www.mollerauto.lv'], true)) {
        throw new RuntimeException('Atļautas tikai mollerauto.lv adreses.');
    }
    if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        throw new RuntimeException('Nederīga URL shēma.');
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $html = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($html === false || $status >= 400) {
        throw new RuntimeException("Neizdevās ielādēt lapu (HTTP $status). " . $error);
    }
    return $html;
}

function absoluteUrl(string $href, string $base): string {
    $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($href === '' || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'javascript:')) return '';
    if (preg_match('~^https?://~i', $href)) return $href;
    if (str_starts_with($href, '//')) return 'https:' . $href;
    $p = parse_url($base);
    $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? 'mollerauto.lv');
    if (str_starts_with($href, '/')) return $origin . $href;
    $path = $p['path'] ?? '/';
    return $origin . rtrim(dirname($path), '/') . '/' . $href;
}

function cleanText(string $text): string {
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function parseListings(string $html, string $pageUrl): array {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xp = new DOMXPath($dom);
    $found = [];

    // Primary Magento-style product links, followed by a conservative URL-pattern fallback.
    $nodes = $xp->query(
        "//a[contains(concat(' ', normalize-space(@class), ' '), ' product-item-link ')]" .
        " | //li[contains(concat(' ', normalize-space(@class), ' '), ' product-item ')]//a[@href]" .
        " | //a[contains(@href, '/used-cars/') and (@href != '')]"
    );

    foreach ($nodes as $a) {
        $href = absoluteUrl($a->getAttribute('href'), $pageUrl);
        if (!$href || !preg_match('~^https://(www\.)?mollerauto\.lv/~i', $href)) continue;
        if (preg_match('~used-cars\.html|/used-cars/?(?:\?|$)~i', $href)) continue;

        $container = $a;
        for ($i = 0; $i < 6 && $container->parentNode; $i++) {
            $container = $container->parentNode;
            $class = $container instanceof DOMElement ? $container->getAttribute('class') : '';
            if (preg_match('/product-item|product-card|product-item-info/i', $class)) break;
        }

        $text = cleanText($container->textContent ?? $a->textContent);
        $title = cleanText($a->textContent);
        if ($title === '') {
            $title = cleanText($a->getAttribute('title'));
        }
        if ($title === '') {
            $title = $text;
        }

        $image = '';
        $img = $xp->query(".//img[@src or @data-src]", $container)->item(0);
        if ($img) $image = $img->getAttribute('data-src') ?: $img->getAttribute('src');

        $price = '';
        if (preg_match('/[\d\s ]+[,\.]\d{2}\s*€/u', $text, $m)) $price = trim($m[0]);
        $year = '';
        if (preg_match('/\b(19|20)\d{2}\b/u', $text, $m)) $year = $m[0];
        $mileage = '';
        if (preg_match('/[\d\s ]+(?:km|км)\b/iu', $text, $m)) $mileage = trim($m[0]);

        $key = strtok($href, '?');
        $found[$key] = [
            'model' => $title,
            'year' => $year,
            'price' => $price,
            'mileage' => $mileage,
            'url' => $href,
            'image' => $image ? absoluteUrl($image, $pageUrl) : '',
            'details' => $text,
        ];
    }
    return array_values($found);
}

function pageUrl(string $base, int $page): string {
    $parts = parse_url($base);
    parse_str($parts['query'] ?? '', $query);
    $query['p'] = $page;
    $new = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? 'mollerauto.lv') . ($parts['path'] ?? '/lv/used-cars.html');
    return $new . '?' . http_build_query($query);
}

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $input = trim((string)($_POST['url'] ?? ''));
        $maxPages = max(1, min(40, (int)($_POST['pages'] ?? 20)));
        if ($input === '') throw new RuntimeException('Ievadi Moller Auto filtra URL.');
        $all = [];
        $visitedPages = [];
        $emptyPages = 0;

        for ($p = 1; $p <= $maxPages; $p++) {
            $url = pageUrl($input, $p);
            $html = fetchPage($url);
            $items = parseListings($html, $url);
            $visitedPages[] = $p;
            $before = count($all);
            foreach ($items as $item) $all[ strtok($item['url'], '?') ] = $item;
            if (count($all) === $before || count($items) === 0) $emptyPages++;
            else $emptyPages = 0;
            if ($emptyPages >= 2) break;
        }

        echo json_encode([
            'ok' => true,
            'count' => count($all),
            'pages_checked' => $visitedPages,
            'cars' => array_values($all),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
?>
<!doctype html>
<html lang="lv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Moller Auto — sludinājumu URL meklētājs</title>
<style>
:root{color-scheme:dark;--bg:#0b1020;--panel:#131b2e;--line:#26334d;--muted:#9aa8bf;--text:#edf3ff;--accent:#65a7ff;--green:#73d6ae}
*{box-sizing:border-box}body{margin:0;background:radial-gradient(ellipse at top,#172744 0,#0b1020 55%);color:var(--text);font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif}
main{max-width:1180px;margin:auto;padding:36px 20px 70px}.eyebrow{color:var(--accent);font-weight:700;letter-spacing:.13em;text-transform:uppercase;font-size:12px}
h1{font-size:clamp(28px,5vw,44px);line-height:1.08;margin:10px 0}p{color:var(--muted)}.panel{background:#121b2dcc;border:1px solid var(--line);border-radius:18px;padding:22px;margin-top:24px;box-shadow:0 18px 60px #0003}
label{display:block;font-weight:650;margin-bottom:8px}input{width:100%;background:#0b1324;border:1px solid #34435e;color:var(--text);border-radius:10px;padding:13px;font:inherit}
.controls{display:grid;grid-template-columns:1fr 130px auto;gap:12px;align-items:end}.btn{border:0;border-radius:10px;padding:13px 18px;background:var(--accent);color:#071326;font-weight:800;cursor:pointer}.btn.secondary{background:#263650;color:var(--text);border:1px solid #40516e}.btn:disabled{opacity:.55;cursor:wait}
.toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin:24px 0 12px}.stats{display:flex;gap:9px;flex-wrap:wrap}.stat{background:#17243a;border:1px solid var(--line);padding:8px 12px;border-radius:9px;color:#c7d5eb}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(265px,1fr));gap:14px}.car{background:var(--panel);border:1px solid var(--line);border-radius:15px;overflow:hidden}.car img{width:100%;height:165px;object-fit:cover;background:#202c40}.carbody{padding:15px}.car h3{margin:0 0 6px;font-size:18px}.price{color:var(--green);font-size:19px;font-weight:800}.meta{font-size:13px;color:var(--muted);min-height:40px}.actions{display:flex;gap:8px;margin-top:13px}.actions a,.actions button{flex:1;text-align:center;text-decoration:none;padding:9px;border-radius:8px;font-weight:700;font-size:13px;border:1px solid #3b4d6c;background:#1a2942;color:var(--text);cursor:pointer}.actions a{background:#d9eaff;color:#10203a;border:0}
#status{margin-top:14px;color:var(--muted)}.error{color:#ff9e9e!important}.empty{padding:36px;text-align:center;color:var(--muted);border:1px dashed #3a4b67;border-radius:14px}
small{color:var(--muted)}@media(max-width:700px){.controls{grid-template-columns:1fr}.controls .btn{width:100%}main{padding:25px 14px 50px}}
</style>
</head>
<body>
<main>
 <div class="eyebrow">Moller Auto · rīks</div>
 <h1>Auto sludinājumu<br>URL meklētājs</h1>
 <p>Ielīmē Moller Auto filtra adresi — rīks pārbaudīs katalogu, apkopos automobiļus un izvilks katra sludinājuma tiešo saiti.</p>
 <section class="panel">
  <form id="searchForm">
   <label for="sourceUrl">Moller Auto filtra URL</label>
   <input id="sourceUrl" name="url" type="url" required value="https://mollerauto.lv/lv/used-cars.html?fuel%5B0%5D=benz%C4%ABns&amp;fuel%5B1%5D=d%C4%ABzelis&amp;gearbox_search=Autom%C4%81tisk%C4%81+p%C4%81rnesumk%C4%81rba&amp;model%5B0%5D=Golf&amp;model%5B1%5D=Kodiaq&amp;model%5B2%5D=Octavia&amp;model%5B3%5D=T-Roc&amp;model%5B4%5D=Passat&amp;p=3&amp;product_list_dir=asc&amp;product_list_order=price&amp;year=2024-2027">
   <div class="controls" style="margin-top:14px">
    <div><label for="pages">Maksimālais lapu skaits</label><input id="pages" name="pages" type="number" min="1" max="40" value="20"></div>
    <div></div>
    <button class="btn" id="submitBtn" type="submit">Meklēt automobiļus</button>
   </div>
  </form>
  <div id="status" role="status">Gatavs. Meklēšana notiek servera pusē, lai apietu pārlūka CORS ierobežojumus.</div>
 </section>
 <div id="results" hidden>
  <div class="toolbar">
   <div><strong>Rezultāti</strong><div class="stats" id="stats"></div></div>
   <div class="actions" style="margin:0"><button class="btn secondary" id="copyAll">Kopēt visas URL</button><button class="btn secondary" id="csv">Eksportēt CSV</button></div>
  </div>
  <div class="grid" id="cars"></div>
 </div>
 <p style="margin-top:26px"><small>Izmanto tikai publiski pieejamos sludinājumus un ievēro Moller Auto vietnes lietošanas noteikumus. Ja vietnes HTML struktūra mainīsies vai serveris bloķēs automatizētus pieprasījumus, parsētāja selektori būs jāpielāgo.</small></p>
</main>
<script>
const form=document.querySelector('#searchForm'),statusEl=document.querySelector('#status'),results=document.querySelector('#results'),carsEl=document.querySelector('#cars'),stats=document.querySelector('#stats'),submitBtn=document.querySelector('#submitBtn');
let cars=[];
form.addEventListener('submit',async e=>{
 e.preventDefault();submitBtn.disabled=true;submitBtn.textContent='Meklē...';results.hidden=true;carsEl.innerHTML='';
 statusEl.className='';statusEl.textContent='Ielādē katalogu un pārbauda lapas. Tas var aizņemt kādu brīdi...';
 try{
  const fd=new FormData(form);
  const r=await fetch('?api=1',{method:'POST',body:fd});
  const data=await r.json();if(!r.ok||!data.ok)throw new Error(data.error||'Neizdevās iegūt datus.');
  cars=data.cars||[];results.hidden=false;
  stats.innerHTML=`<span class="stat">${data.count} automobiļi</span><span class="stat">${data.pages_checked.length} lapas pārbaudītas</span>`;
  if(!cars.length){carsEl.innerHTML='<div class="empty">Automobiļi netika atrasti. Iespējams, Moller Auto ir mainījis lapas struktūru.</div>';}
  cars.forEach((car,i)=>{
   const card=document.createElement('article');card.className='car';
   const img=car.image?`<img loading="lazy" src="${esc(car.image)}" alt="">`:'<div style="height:165px;background:#202c40"></div>';
   card.innerHTML=`${img}<div class="carbody"><h3>${esc(car.model||'Moller Auto automobilis')}</h3><div class="price">${esc(car.price||'Cena nav nolasīta')}</div><div class="meta">${esc([car.year,car.mileage].filter(Boolean).join(' · '))}</div><div class="actions"><a href="${esc(car.url)}" target="_blank" rel="noopener">Atvērt sludinājumu ↗</a><button type="button" data-copy="${i}">Kopēt URL</button></div></div>`;
   carsEl.appendChild(card);
  });
  statusEl.textContent='Pabeigts. Atrasti '+data.count+' unikāli sludinājumi.';
 }catch(err){statusEl.className='error';statusEl.textContent='Kļūda: '+err.message;}
 finally{submitBtn.disabled=false;submitBtn.textContent='Meklēt automobiļus';}
});
function esc(v){return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
carsEl.addEventListener('click',e=>{const b=e.target.closest('[data-copy]');if(b){navigator.clipboard.writeText(cars[Number(b.dataset.copy)].url);b.textContent='Nokopēts';}});
document.querySelector('#copyAll').addEventListener('click',async()=>{await navigator.clipboard.writeText(cars.map(c=>c.url).join('\n'));statusEl.textContent='Visas sludinājumu adreses nokopētas.';});
document.querySelector('#csv').addEventListener('click',()=>{
 const rows=[['Modelis','Gads','Cena','Nobraukums','URL'],...cars.map(c=>[c.model,c.year,c.price,c.mileage,c.url])];
 const csv=rows.map(r=>r.map(v=>'"'+String(v??'').replace(/"/g,'""')+'"').join(';')).join('\r\n');
 const a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['\ufeff'+csv],{type:'text/csv;charset=utf-8'}));a.download='moller-auto-sludinajumi.csv';a.click();URL.revokeObjectURL(a.href);
});
</script>
</body>
</html>
