<?php
$distance = $_POST['distance'] ?? '';
$consumption = $_POST['consumption'] ?? '';
$price = $_POST['price'] ?? '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $distance = (float)$distance;
    $consumption = (float)$consumption;
    $price = (float)$price;

    if ($distance > 0 && $consumption > 0 && $price >= 0) {
        $litres = $distance * $consumption / 100;
        $cost = $litres * $price;

        $result = [
            'distance' => $distance,
            'litres' => $litres,
            'cost' => $cost,
            'cost_per_km' => $cost / $distance
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="lv">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Degvielas kalkulators</title>

<style>
body {
    font-family: Arial, sans-serif;
    background: #f1f3f5;
    margin: 0;
    padding: 20px;
}
.container {
    max-width: 600px;
    margin: auto;
    background: white;
    padding: 25px;
    border-radius: 12px;
}
input {
    width: 100%;
    box-sizing: border-box;
    padding: 12px;
    margin: 8px 0 16px;
}
button {
    padding: 12px 20px;
    background: #1769aa;
    color: white;
    border: 0;
    cursor: pointer;
}
.result {
    margin-top: 20px;
    padding: 20px;
    background: #e8f4ff;
}
</style>
</head>

<body>

<div class="container">

<h1>Degvielas kalkulators</h1>

<form method="post">

<label>Brauciena attālums (km)</label>
<input type="number" step="0.01" min="0"
name="distance" required
value="<?= htmlspecialchars((string)$distance) ?>">

<label>Degvielas patēriņš (l/100 km)</label>
<input type="number" step="0.01" min="0"
name="consumption" required
value="<?= htmlspecialchars((string)$consumption) ?>">

<label>Degvielas cena (EUR/l)</label>
<input type="number" step="0.001" min="0"
name="price" required
value="<?= htmlspecialchars((string)$price) ?>">

<button type="submit">Aprēķināt</button>

</form>

<?php if ($result): ?>

<div class="result">

<h2>Aprēķina rezultāts</h2>

<p>
<strong>Distance:</strong>
<?= number_format($result['distance'], 2, ',', ' ') ?> km
</p>

<p>
<strong>Degvielas patēriņš:</strong>
<?= number_format($result['litres'], 2, ',', ' ') ?> l
</p>

<p>
<strong>Degvielas izmaksas:</strong>
<?= number_format($result['cost'], 2, ',', ' ') ?> EUR
</p>

<p>
<strong>Izmaksas uz 1 km:</strong>
<?= number_format($result['cost_per_km'], 3, ',', ' ') ?> EUR/km
</p>

</div>

<?php endif; ?>

</div>

</body>
</html>