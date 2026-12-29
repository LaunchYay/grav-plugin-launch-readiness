<?php
// Every line that the fixture site must give, and nothing to mend beside it.
$found = [];
foreach (json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR) as $one) {
    $found[$one['level'] . ' ' . $one['check']] = $one['where'];
}
$must = [
    'ok site title' => [],
    'mend unfinished words' => ['/about (lorem ipsum)'],
    'mend links' => ['/ -> /nowhere', '/ -> /draft', '/ -> /files/missing.pdf'],
    'mend titles' => ['/untitled'],
    'look same title' => ['/about and /team'],
    'look noindex' => ['/', '/team'],
    'look not published' => ['/draft'],
    'look empty pages' => ['/untitled'],
    'mend live noindex' => [],
    'mend live share picture' => ['/share.png'],
];
$wrong = 0;
foreach ($must as $key => $where) {
    if (!array_key_exists($key, $found) || ($where && array_diff($where, $found[$key])) || ($where && array_diff($found[$key], $where))) {
        echo "NOT AS EXPECTED: $key, wanted ", json_encode($where, 64), ', got ', json_encode($found[$key] ?? null, 64), "\n";
        $wrong++;
    }
}
foreach ($found as $key => $where) {
    if (strpos($key, 'mend') === 0 && !isset($must[$key]) && $key !== 'mend live files' && $key !== 'mend errors') {
        echo "TOO MUCH: $key ", json_encode($where, 64), "\n";
        $wrong++;
    }
}
echo $wrong ? "$wrong wrong\n" : "all as expected\n";
exit($wrong ? 1 : 0);
