<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

$rates = ["master" => 0.6, "stockist" => 0.7, "agen" => 0.8, "pelanggan" => 1.0];

function seed_products(): array
{
    return [[
        "id" => "samma-denim",
        "name" => "D'Herbs Samma Denim Bag",
        "line" => "Beg tangan berkilat sederhana, Medium Glossy, bersama kotak.",
        "sell" => 100.0,
        "cost" => 55.0,
    ]];
}

function data_path(): string
{
    $dir = dirname(__DIR__, 2) . "/dherbs-data";
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        $dir = __DIR__ . "/data";
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
    }
    return $dir . "/db.json";
}

function empty_db(): array
{
    return ["agents" => [], "orders" => [], "sales" => [], "dropships" => [], "tokens" => [], "products" => [], "checkouts" => []];
}

function load_db(): array
{
    $path = data_path();
    $db = empty_db();
    if (is_file($path)) {
        $raw = file_get_contents($path);
        if ($raw === false) fail("Rekod kedai tidak boleh dibaca.", 503);
        $parsed = json_decode($raw, true);
        if (!is_array($parsed)) fail("Rekod kedai tidak boleh dibaca.", 503);
        $db = array_merge($db, $parsed);
    }
    if (empty($db["products"])) $db["products"] = seed_products();
    return $db;
}

function lock_db(): void
{
    $lock = @fopen(data_path() . ".lock", "c");
    if ($lock === false || !flock($lock, LOCK_EX)) fail("Kedai tidak dapat menyimpan rekod buat masa ini.", 503);
    register_shutdown_function(static function () use ($lock): void {
        fclose($lock);
    });
}

function save_db(array $db): void
{
    $path = data_path();
    $json = json_encode($db, JSON_UNESCAPED_UNICODE);
    $temp = @tempnam(dirname($path), "db-");
    if ($temp === false) fail("Rekod tidak boleh disimpan.", 503);
    if ($json === false || @file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $path)) {
        @unlink($temp);
        fail("Rekod tidak boleh disimpan.", 503);
    }
}

function setup_key(): string
{
    $configured = getenv("DHERBS_SETUP_KEY");
    if ($configured !== false && $configured !== "") return $configured;
    $path = dirname(__DIR__, 2) . "/dherbs-data/house-setup.key";
    return is_readable($path) ? trim((string)file_get_contents($path)) : "";
}

function uid(): string
{
    return bin2hex(random_bytes(8));
}

function round2(float $n): float
{
    return round($n, 2);
}

function unit_price(array $product, string $tier): float
{
    global $rates;
    return round2($product["sell"] * $rates[$tier]);
}

function visible_products(array $db, bool $withCost): array
{
    $out = [];
    foreach ($db["products"] as $product) {
        $row = [
            "id" => $product["id"],
            "name" => $product["name"],
            "line" => $product["line"],
            "sell" => (float)$product["sell"],
        ];
        if ($withCost) {
            $row["cost"] = (float)$product["cost"];
        }
        $out[] = $row;
    }
    return $out;
}

function quote(array $lines, array $map): array
{
    $pay = function (string $tier) use ($lines, $map): float {
        $sum = 0.0;
        foreach ($lines as $line) {
            $sum += unit_price($map[$line["productId"]], $tier) * $line["qty"];
        }
        return round2($sum);
    };
    $master = $pay("master");
    if ($master >= 15000) return ["tier" => "master", "total" => $master];
    $stockist = $pay("stockist");
    if ($stockist >= 5000) return ["tier" => "stockist", "total" => $stockist];
    $agen = $pay("agen");
    if ($agen >= 500) return ["tier" => "agen", "total" => $agen];
    return ["tier" => "pelanggan", "total" => $pay("pelanggan")];
}

function visible_db(array $db, array $me): array
{
    $house = $me["rank"] === "rumah";
    $id = $me["id"];
    $orders = array_values(array_filter($db["orders"], static function (array $order) use ($house, $id): bool {
        return $house || $order["buyerId"] === $id || ($order["supplierId"] ?? null) === $id;
    }));
    $known = [$id => true];
    if (!empty($me["supplierId"])) $known[$me["supplierId"]] = true;
    foreach ($orders as $order) {
        $known[$order["buyerId"]] = true;
        if (!empty($order["supplierId"])) $known[$order["supplierId"]] = true;
    }

    $agents = [];
    foreach ($db["agents"] as $agent) {
        if ($agent["id"] === $id) {
            unset($agent["password"], $agent["pin"]);
            $agents[] = $agent;
        } elseif ($house || isset($known[$agent["id"]])) {
            $agents[] = array_intersect_key($agent, array_flip(["id", "name", "rank"]));
        }
    }
    return [
        "agents" => $agents,
        "orders" => $orders,
        "sales" => array_values(array_filter($db["sales"], static fn (array $sale): bool =>
            $house || $sale["agentId"] === $id)),
        "dropships" => array_values(array_filter($db["dropships"], static fn (array $order): bool =>
            $house || $order["agentId"] === $id)),
    ];
}

function actor(array $db, string $token): ?array
{
    $agentId = $db["tokens"][$token] ?? null;
    if (!$agentId) return null;
    foreach ($db["agents"] as $agent) {
        if ($agent["id"] === $agentId) return $agent;
    }
    return null;
}

function fail(string $error, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(["ok" => false, "error" => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function ok(array $payload): void
{
    echo json_encode(["ok" => true] + $payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode(file_get_contents("php://input") ?: "{}", true);
if (!is_array($body)) $body = [];
$action = $_GET["action"] ?? ($body["action"] ?? "");
$token = $_SERVER["HTTP_X_DHERBS_TOKEN"] ?? ($body["token"] ?? "");
if (!is_string($action) || !is_string($token)) fail("Permintaan tidak sah.");
$readOnly = in_array($action, ["status", "katalog", "state"], true);
if ($_SERVER["REQUEST_METHOD"] !== ($readOnly ? "GET" : "POST")) {
    fail("Kaedah permintaan tidak disokong.", 405);
}

if ($action === "katalog") {
    ok(["products" => visible_products(load_db(), false)]);
}

if ($action === "status") {
    $db = load_db();
    $ada = false;
    foreach ($db["agents"] as $agent) {
        if ($agent["rank"] === "rumah") $ada = true;
    }
    ok(["rumah" => $ada, "setupAvailable" => !$ada && strlen(setup_key()) >= 32]);
}

if (!$readOnly) lock_db();
$db = load_db();

if ($action === "buka" || $action === "daftar" || $action === "masuk") {
    $name = trim((string)($body["name"] ?? ""));
    $phone = preg_replace("/\s+/", "", (string)($body["phone"] ?? ""));
    $username = strtolower(preg_replace("/\s+/", "", (string)($body["username"] ?? "")));
    $email = strtolower(trim((string)($body["email"] ?? "")));
    $password = (string)($body["password"] ?? "");
    $rank = (string)($body["rank"] ?? "ejen");
    $code = strtoupper(trim((string)($body["code"] ?? "")));

    if ($action === "masuk") {
        $key = strtolower(trim((string)($body["username"] ?? "")));
        foreach ($db["agents"] as $agent) {
            $match = $agent["username"] === $key || $agent["phone"] === $key || $agent["email"] === $key;
            if ($match && password_verify($password, $agent["password"])) {
                $issued = uid() . uid();
                $db["tokens"][$issued] = $agent["id"];
                save_db($db);
                ok(["token" => $issued, "agent" => ["id" => $agent["id"], "name" => $agent["name"], "rank" => $agent["rank"]], "db" => visible_db($db, $agent)]);
            }
        }
        fail("Akaun atau kata laluan tidak sepadan.", 401);
    }

    if (strlen($name) < 2) fail("Nama perlu diisi.");
    if (strlen($phone) < 9) fail("Nombor telefon perlu diisi.");
    if (strlen($username) < 3) fail("Username sekurang-kurangnya 3 aksara.");
    if (strlen($password) < 6) fail("Kata laluan sekurang-kurangnya 6 aksara.");
    foreach ($db["agents"] as $agent) {
        if ($agent["phone"] === $phone || $agent["username"] === $username) {
            fail("Telefon atau username ini sudah ada akaun.");
        }
    }

    if ($action === "buka") {
        $key = setup_key();
        $submitted = $body["setupKey"] ?? "";
        if (strlen($key) < 32 || !is_string($submitted) || !hash_equals($key, $submitted)) {
            fail("Kod penyediaan meja rumah tidak sah.", 403);
        }
        foreach ($db["agents"] as $agent) {
            if ($agent["rank"] === "rumah") fail("Meja rumah sudah dibuka.");
        }
        $rank = "rumah";
    } elseif ($rank !== "ejen" && $rank !== "dropship") {
        fail("Pangkat ini tidak dibuka pada borang.");
    }

    $supplierId = null;
    if ($rank === "ejen" && $code !== "") {
        $supplier = null;
        foreach ($db["agents"] as $agent) {
            if ($agent["code"] === $code) $supplier = $agent;
        }
        if (!$supplier) fail("Kod inventori tidak dijumpai.");
        if ($supplier["rank"] !== "ejen") fail("Kod ini bukan pemegang inventori.");
        $supplierId = $supplier["id"];
    }

    $base = strtoupper(substr(preg_replace("/[^a-zA-Z]/", "", $name) ?: "EJN", 0, 4));
    do {
        $inventory = $base . random_int(10, 99);
        $taken = false;
        foreach ($db["agents"] as $agent) {
            if ($agent["code"] === $inventory) $taken = true;
        }
    } while ($taken);

    $agent = [
        "id" => uid(),
        "name" => $name,
        "phone" => $phone,
        "username" => $username,
        "email" => $email,
        "password" => password_hash($password, PASSWORD_DEFAULT),
        "pin" => "",
        "code" => $inventory,
        "rank" => $rank,
        "supplierId" => $supplierId,
        "createdAt" => gmdate("c"),
    ];
    $db["agents"][] = $agent;
    $issued = uid() . uid();
    $db["tokens"][$issued] = $agent["id"];
    save_db($db);
    ok(["token" => $issued, "agent" => ["id" => $agent["id"], "name" => $agent["name"], "rank" => $agent["rank"]], "db" => visible_db($db, $agent)]);
}

$me = actor($db, (string)$token);
if (!$me) fail("Sesi tamat. Masuk semula.", 401);

if ($action === "state") {
    ok(["db" => visible_db($db, $me), "products" => visible_products($db, $me["rank"] === "rumah")]);
}

if ($action === "sasaran") {
    $month = $body["month"] ?? null;
    $amount = $body["amount"] ?? null;
    if (!is_string($month) || !preg_match("/^20[0-9]{2}-(0[1-9]|1[0-2])$/D", $month)
        || !is_numeric($amount) || !is_finite((float)$amount) || $amount < 0 || $amount > 100000000) {
        fail("Sasaran atau bulan tidak sah.");
    }
    foreach ($db["agents"] as &$agent) {
        if ($agent["id"] === $me["id"]) {
            $agent["targets"][$month] = round2((float)$amount);
            break;
        }
    }
    unset($agent);
    save_db($db);
    ok([]);
}

if ($action === "jualan-runcit") {
    if ($me["rank"] !== "ejen") fail("Hanya ejen boleh merekod jualan stok.", 403);
    $id = $body["productId"] ?? null;
    $requestId = $body["requestId"] ?? null;
    $selling = $body["price"] ?? null;
    $customer = $body["customerRef"] ?? "";
    if (!is_string($id) || !is_string($requestId) || !preg_match("/^[a-zA-Z0-9-]{16,64}$/D", $requestId)
        || !is_numeric($selling) || !is_finite((float)$selling) || $selling <= 0 || $selling > 1000000
        || !is_string($customer) || strlen($customer) > 90) fail("Butiran jualan tidak sah.");
    $selling = round2((float)$selling);
    $customer = trim($customer);
    $sold = 0;
    foreach ($db["sales"] as $sale) {
        if ($sale["agentId"] !== $me["id"]) continue;
        if (($sale["requestId"] ?? null) === $requestId) {
            if ($sale["productId"] !== $id || (float)$sale["revenue"] !== $selling || $sale["customerRef"] !== $customer) {
                fail("Jualan ini sudah direkod dengan butiran lain.", 409);
            }
            ok([]);
        }
        if ($sale["productId"] === $id && $sale["kind"] === "runcit") $sold += $sale["qty"];
    }
    $lots = [];
    $reserved = 0;
    foreach ($db["orders"] as $order) {
        if ($order["productId"] !== $id) continue;
        if ($order["buyerId"] === $me["id"] && $order["status"] !== "menunggu-bayaran") $lots[] = $order;
        if (($order["supplierId"] ?? null) === $me["id"]) {
            if ($order["status"] === "menunggu-bayaran") $reserved += $order["qty"];
            else $sold += $order["qty"];
        }
    }
    if (array_sum(array_column($lots, "qty")) <= $sold + $reserved) fail("Tiada stok tersedia untuk dijual.", 409);
    usort($lots, static fn($first, $second) => strcmp($first["at"], $second["at"]));
    foreach ($lots as $lot) {
        if ($sold >= $lot["qty"]) {
            $sold -= $lot["qty"];
            continue;
        }
        $db["sales"][] = ["id" => uid(), "agentId" => $me["id"], "productId" => $id,
            "requestId" => $requestId, "qty" => 1, "revenue" => $selling,
            "customerRef" => $customer, "amount" => round2($selling - $lot["price"]),
            "note" => "Jualan runcit", "kind" => "runcit", "at" => gmdate("c")];
        save_db($db);
        ok([]);
    }
    fail("Kos stok tidak dijumpai.", 409);
}

if ($action === "beli" || $action === "dropship") {
    $dropship = $action === "dropship";
    if ($me["rank"] !== ($dropship ? "dropship" : "ejen")) fail("Troli ini tidak tersedia untuk akaun anda.", 403);
    $requestId = $body["requestId"] ?? null;
    if ($requestId !== null && (!is_string($requestId) || !preg_match("/^[a-zA-Z0-9-]{16,64}$/D", $requestId))) {
        fail("Rujukan troli tidak sah.");
    }
    $requestKey = $me["id"] . ":" . $action . ":" . $requestId;

    $lines = $body["lines"] ?? [];
    if (!is_array($lines) || count($lines) === 0) fail("Troli kosong.");
    $map = [];
    foreach ($db["products"] as $product) {
        $map[$product["id"]] = $product;
    }
    $quantities = [];
    foreach ($lines as $line) {
        $id = $line["productId"] ?? null;
        $qty = $line["qty"] ?? null;
        if (!is_string($id) || !isset($map[$id]) || !is_int($qty) || $qty < 1 || $qty > 400) {
            fail("Kuantiti tidak sah.");
        }
        $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        if ($quantities[$id] > 400) fail("Kuantiti tidak sah.");
    }
    $clean = [];
    foreach ($quantities as $id => $qty) $clean[] = ["productId" => $id, "qty" => $qty];

    if ($dropship) {
        $customer = trim((string)($body["customer"] ?? ""));
        $phone = preg_replace("/[\s-]+/", "", (string)($body["phone"] ?? ""));
        $address = trim((string)($body["address"] ?? ""));
        if (strlen($customer) < 2 || strlen($customer) > 200) fail("Nama pelanggan tidak sah.");
        if (!preg_match("/^\+?[0-9]{9,15}$/D", $phone)) fail("Telefon pelanggan tidak sah.");
        if (strlen($address) < 8 || strlen($address) > 1000) fail("Alamat penghantaran tidak sah.");
    }
    $signature = hash("sha256", json_encode([$clean, $customer ?? null, $phone ?? null, $address ?? null], JSON_THROW_ON_ERROR));
    if ($requestId !== null && isset($db["checkouts"][$requestKey])) {
        $previous = $db["checkouts"][$requestKey];
        if ($previous["signature"] !== $signature) {
            fail("Troli ini sudah dihantar dengan butiran lain. Semak rekod anda sebelum membuat pesanan baharu.", 409);
        }
        ok($previous["receipt"] + ["db" => visible_db($db, $me)]);
    }
    $priced = quote($clean, $map);
    $at = gmdate("c");
    $receiptId = uid();
    foreach ($clean as $line) {
        $product = $map[$line["productId"]];
        $unit = unit_price($product, $priced["tier"]);
        if ($dropship) {
            $db["dropships"][] = [
                "id" => uid(),
                "receiptId" => $receiptId,
                "agentId" => $me["id"],
                "productId" => $line["productId"],
                "qty" => $line["qty"],
                "customer" => $customer,
                "phone" => $phone,
                "address" => $address,
                "housePrice" => round2($unit * $line["qty"]),
                "margin" => round2(($product["sell"] - $unit) * $line["qty"]),
                "status" => "menunggu-bayaran",
                "at" => $at,
            ];
            continue;
        }
        $db["orders"][] = [
            "id" => uid(),
            "receiptId" => $receiptId,
            "buyerId" => $me["id"],
            "productId" => $line["productId"],
            "price" => $unit,
            "qty" => $line["qty"],
            "source" => "rumah",
            "supplierId" => null,
            "tier" => $priced["tier"],
            "status" => "menunggu-bayaran",
            "at" => $at,
        ];
    }
    $receipt = $priced + ["receiptId" => $receiptId];
    if ($requestId !== null) $db["checkouts"][$requestKey] = ["signature" => $signature, "receipt" => $receipt];
    save_db($db);
    ok($receipt + ["db" => visible_db($db, $me)]);
}

if ($action === "sahkan") {
    if ($me["rank"] !== "rumah") fail("Hanya rumah yang mengesahkan bayaran syarikat.");
    $receiptId = (string)($body["receiptId"] ?? "");
    $found = false;
    foreach ($db["orders"] as &$order) {
        if ($order["receiptId"] === $receiptId && $order["status"] === "menunggu-bayaran" && $order["source"] === "rumah") {
            $order["confirmedAt"] = gmdate("c");
            $order["status"] = "disahkan";
            $found = true;
        }
    }
    unset($order);
    if (!$found) fail("Resit menunggu tidak dijumpai.");
    save_db($db);
    ok(["db" => visible_db($db, $me)]);
}

if ($action === "sahkan-dropship" || $action === "hantar") {
    if ($me["rank"] !== "rumah") fail("Tindakan ini hanya tersedia kepada Rumah.", 403);
    $id = $body["orderId"] ?? null;
    if (!is_string($id) || $id === "") fail("Rujukan pesanan tidak sah.");
    $confirm = $action === "sahkan-dropship";
    $from = $confirm ? "menunggu-bayaran" : "disahkan";
    $to = $confirm ? "disahkan" : "dihantar";
    $updated = false;
    foreach ($db["dropships"] as &$order) {
        if (($order["receiptId"] ?? $order["id"]) !== $id) continue;
        if ($order["status"] === $to || ($confirm && $order["status"] === "dihantar")) continue;
        if ($order["status"] !== $from) fail("Sahkan bayaran sebelum menandakan penghantaran.", 409);
        if ($confirm) $order["confirmedAt"] = gmdate("c");
        $order["status"] = $to;
        $updated = true;
    }
    unset($order);
    if ($updated) {
        save_db($db);
    } else {
        $matching = array_filter($db["dropships"], static fn (array $order): bool =>
            ($order["receiptId"] ?? $order["id"]) === $id);
        if (!$matching) fail("Pesanan tidak dijumpai.", 404);
    }
    ok(["db" => visible_db($db, $me)]);
}

fail("Tindakan tidak dikenali.");
