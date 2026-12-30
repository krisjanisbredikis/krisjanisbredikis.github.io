<?php

function geocodeLocation($name) {

    $url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q='
        . urlencode($name);

    $context = stream_context_create([
        'http' => [
            'header' => "User-Agent: DistanceCalculator/1.0\r\n",
            'timeout' => 15
        ]
    ]);

    $response = @file_get_contents($url, false, $context);

    if (!$response) {
        return false;
    }

    $data = json_decode($response, true);

    if (empty($data[0])) {
        return false;
    }

    return [
        'lat' => $data[0]['lat'],
        'lon' => $data[0]['lon'],
        'name' => $name
    ];
}

function getRoute($points) {

    $coordinates = [];

    foreach ($points as $point) {
        $coordinates[] = $point['lon'] . ',' . $point['lat'];
    }

    $url = 'https://router.project-osrm.org/route/v1/driving/'
        . implode(';', $coordinates)
        . '?overview=false';

    $context = stream_context_create([
        'http' => [
            'header' => "User-Agent: DistanceCalculator/1.0\r\n",
            'timeout' => 30
        ]
    ]);

    $response = @file_get_contents($url, false, $context);

    if (!$response) {
        return false;
    }

    $data = json_decode($response, true);

    if (($data['code'] ?? '') !== 'Ok') {
        return false;
    }

    return $data['routes'][0]['legs'];
}

$input = '';
$points = [];
$legs = [];
$totalDistance = 0;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $input = trim($_POST['locations'] ?? '');

    $locations = array_filter(
        array_map('trim', preg_split('/[\r\n]+/', $input))
    );

    if (count($locations) < 2) {
        $error = 'Ievadi vismaz divus punktus.';
    } else {

        foreach ($locations as $location) {

            $point = geocodeLocation($location);

            if (!$point) {
                $error = 'Neizdevās atrast vietu: ' . $location;
                break;
            }

            $points[] = $point;

            // Nominatim publiskajam serverim ievēro pieprasījumu ierobežojumus.
            sleep(1);
        }

        if (!$error && count($points) >= 2) {

            $legs = getRoute($points);

            if ($legs === false) {
                $error = 'Neizdevās aprēķināt maršrutu.';
            } else {

                foreach ($legs as $leg) {
                    $totalDistance += $leg['distance'];
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="lv">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Attālumu kalkulators</title>

<style>

body {
    font-family: Arial, sans-serif;
    background: #f1f3f5;
    margin: 0;
    padding: 20px;
}

.container {
    max-width: 800px;
    margin: auto;
    background: white;
    padding: 25px;
    border-radius: 12px;
}

textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 12px;
    min-height: 250px;
    margin: 10px 0;
}

button {
    padding: 12px 20px;
    background: #1769aa;
    color: white;
    border: none;
    cursor: pointer;
}

.result {
    margin-top: 25px;
    padding: 20px;
    background: #e8f4ff;
}

table {
    width: 100%;
    border-collapse: collapse;
}

td, th {
    padding: 10px;
    border-bottom: 1px solid #ddd;
    text-align: left;
}

.error {
    background: #ffe5e5;
    padding: 15px;
    margin-top: 20px;
}

</style>

</head>

<body>

<div class="container">

<h1>Attālumu kalkulators</h1>

<p>
Ievadi katru maršruta punktu atsevišķā rindā.
</p>

<form method="post">

<textarea name="locations" required
placeholder="Jelgava&#10;Rīga&#10;Pärnu&#10;Tallinn"><?= htmlspecialchars($input) ?></textarea>

<button type="submit">Aprēķināt maršrutu</button>

</form>

<?php if ($error): ?>

<div class="error">
<?= htmlspecialchars($error) ?>
</div>

<?php endif; ?>

<?php if ($legs && !$error): ?>

<div class="result">

<h2>Maršruta rezultāts</h2>

<table>

<thead>
<tr>
<th>Posms</th>
<th>Attālums</th>
</tr>
</thead>

<tbody>

<?php foreach ($legs as $i => $leg): ?>

<tr>
<td>
<?= htmlspecialchars($points[$i]['name']) ?>
→
<?= htmlspecialchars($points[$i+1]['name']) ?>
</td>

<td>
<?= number_format($leg['distance'] / 1000, 2, ',', ' ') ?> km
</td>
</tr>

<?php endforeach; ?>

</tbody>

</table>

<h2>
Kopējais attālums:
<?= number_format($totalDistance / 1000, 2, ',', ' ') ?> km
</h2>

</div>

<?php endif; ?>

</div>

</body>
</html>