<?php
// Pure price calculation tests: no application bootstrap or database connection.
namespace App\Http\Controllers { class Controller {} }
namespace {
    require $argv[1] ?? __DIR__.'/../app/Http/Controllers/ParcelPriceController.php';
    use App\Http\Controllers\ParcelPriceController;
    function check(bool $ok, string $message): void { if (!$ok) { throw new \RuntimeException($message); } }
    $place = ['city' => 'Osmaniye', 'district' => 'Merkez', 'neighborhood' => 'Raufbey Mahallesi'];
    $rows = [];
    foreach ([100, 200, 300, 400, 500] as $rate) {
        $rows[] = (object) ['city_id' => 'OSMANİYE', 'district_id' => 'MERKEZ', 'neighborhood_id' => 'Raufbey', 'price' => $rate*100, 'square_meters' => 100];
    }
    $result = ParcelPriceController::calculate($rows, $place);
    check($result['count'] === 5 && $result['price_per_m2'] === 300.0, 'Five offer arithmetic average');
    $rows[] = (object) ['city_id' => 'Adana', 'district_id' => 'Merkez', 'neighborhood_id' => 'Raufbey', 'price' => 9999999, 'square_meters' => 1];
    $rows[] = (object) ['city_id' => 'Osmaniye', 'district_id' => 'Kadirli', 'neighborhood_id' => 'Raufbey', 'price' => 9999999, 'square_meters' => 1];
    check(ParcelPriceController::calculate($rows, $place)['count'] === 5, 'City and district isolation');
    $result = ParcelPriceController::calculate(array_slice($rows, 0, 4), $place);
    check($result['count'] === 4 && $result['price_per_m2'] === null && $result['message'] === 'yeterli veri yok', 'Four offers insufficient');
    check(ParcelPriceController::calculate([], $place)['price_per_m2'] === null, 'No offers: no invented value');
    echo "PASS: 5/4/0 offers, arithmetic m2 average, Turkish place normalization and city/district isolation\n";
}
