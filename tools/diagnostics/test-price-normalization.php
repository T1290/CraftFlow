<?php
$amounts = ['100', '100.5', '100.50', '1250.75'];

foreach ($amounts as $amount) {
    $parts = explode('.', $amount, 2);

    $cents =
        ((int) $parts[0] * 100) +
        (int) str_pad($parts[1] ?? '', 2, '0');

    $normalized =
        intdiv($cents, 100) . '.' .
        str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

    echo $amount . ' => ' . $normalized . PHP_EOL;
}
