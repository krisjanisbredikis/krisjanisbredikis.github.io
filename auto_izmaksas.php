<?php
// Ievades lauki: atslēga => nosaukums
$lauki = [
    'nobraukums'  => 'Nobraukums gadā (km)',
    'paterins'    => 'Degvielas patēriņš (l/100 km)',
    'cena'        => 'Degvielas cena (€/l)',
    'octa'        => 'OCTA gadā (€)',
    'kasko'       => 'KASKO gadā (€)',
    'nodoklis'    => 'Transportlīdzekļa nodoklis gadā (€)',
    'apskate'     => 'Tehniskā apskate gadā (€)',
    'apkope'      => 'Apkope un remonts gadā (€)',
    'riepas'      => 'Riepas gadā (€)',
    'citi'        => 'Citi izdevumi gadā (€)',
];

$vertibas = array_fill_keys(array_keys($lauki), '');
$kludas = [];
$rezultati = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['notirit'])) {
    $skaitli = [];
    foreach ($lauki as $atslega => $nosaukums) {
        $ievade = $_POST[$atslega] ?? '';
        $ievade = is_string($ievade) ? trim($ievade) : '';
        $vertibas[$atslega] = $ievade;

        // Pieņem gan komatu, gan punktu; tukšs lauks = 0
        $tirs = str_replace(',', '.', $ievade === '' ? '0' : $ievade);
        if (!is_numeric($tirs) || $tirs < 0 || !is_finite((float)$tirs)) {
            $kludas[] = "$nosaukums: ievadiet pozitīvu skaitli vai 0.";
        } else {
            $skaitli[$atslega] = (float)$tirs;
        }
    }

    if (!$kludas) {
        $degviela = $skaitli['nobraukums'] / 100 * $skaitli['paterins'] * $skaitli['cena'];
        $fiksetas = 0;
        foreach (['octa', 'kasko', 'nodoklis', 'apskate', 'apkope', 'riepas', 'citi'] as $a) {
            $fiksetas += $skaitli[$a];
        }
        $kopa = $degviela + $fiksetas;

        $rezultati = [
            'Degviela gadā (€)'        => $degviela,
            'Pārējie izdevumi gadā (€)' => $fiksetas,
            'Kopā gadā (€)'            => $kopa,
            'Vidēji mēnesī (€)'        => $kopa / 12,
        ];
        if ($skaitli['nobraukums'] > 0) {
            $rezultati['Izmaksas par 1 km (€)'] = $kopa / $skaitli['nobraukums'];
        }

        // Eksports uz CSV (atveras Excel)
        if (isset($_POST['eksportet'])) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="auto_izmaksas_' . date('Y-m-d') . '.csv"');
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF"); // BOM latviešu burtiem

            $rinda = fn(array $r) => fputcsv($f, $r, ';', '"', '');
            $rinda(['Rādītājs', 'Vērtība']);
            foreach ($lauki as $a => $n) {
                $rinda([$n, number_format($skaitli[$a], 2, ',', '')]);
            }
            $rinda([]);
            foreach ($rezultati as $n => $v) {
                $rinda([$n, number_format($v, 2, ',', '')]);
            }
            fclose($f);
            exit;
        }
    }
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="lv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auto izmaksu kalkulators</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 30rem; margin: 2rem auto; padding: 0 1rem; color: #17212b; }
        label { display: block; margin-top: .8rem; }
        input { width: 100%; box-sizing: border-box; padding: .5rem; font-size: 1rem; border: 1px solid #8a97a5; border-radius: 4px; }
        .pogas { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1.2rem; }
        button { padding: .6rem 1rem; font-size: 1rem; cursor: pointer; border: 1px solid #14532d; border-radius: 4px; background: #fff; color: #14532d; }
        button.galvena { background: #14532d; color: #fff; }
        table { width: 100%; border-collapse: collapse; margin-top: 1.5rem; }
        td { padding: .5rem 0; border-bottom: 1px solid #d5dbe1; }
        td:last-child { text-align: right; font-weight: 600; }
        .kluda { color: #b91c1c; }
    </style>
</head>
<body>
    <h1>Auto izmaksu kalkulators</h1>

    <?php foreach ($kludas as $k): ?>
        <p class="kluda"><?= h($k) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <?php foreach ($lauki as $a => $n): ?>
            <label for="<?= $a ?>"><?= h($n) ?></label>
            <input type="text" inputmode="decimal" id="<?= $a ?>" name="<?= $a ?>" value="<?= h($vertibas[$a]) ?>">
        <?php endforeach; ?>

        <div class="pogas">
            <button type="submit" name="aprekinat" class="galvena">Aprēķināt</button>
            <button type="submit" name="eksportet">Eksportēt CSV</button>
            <button type="submit" name="notirit">Notīrīt vērtības</button>
        </div>
    </form>

    <?php if ($rezultati): ?>
        <table>
            <?php foreach ($rezultati as $n => $v): ?>
                <tr><td><?= h($n) ?></td><td><?= number_format($v, 2, ',', ' ') ?></td></tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</body>
</html>
