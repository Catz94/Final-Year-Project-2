<?php

use App\Http\Controllers\VoiceInterviewController;
use App\Services\LocalVoiceInterviewService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$availableDepartments = DB::table('department as d')
    ->whereExists(fn ($query) => $query->selectRaw('1')->from('doctor as x')
        ->whereColumn('x.deptId', 'd.deptId')->where('x.isAvailable', 1))
    ->orderBy('d.deptName')->pluck('d.deptName')->all();

$cases = [
    ['zh', '我饭后常常胃酸倒流和胸口灼热，已经两个月了，吞咽正常，没有呕血、黑便、持续呕吐或剧烈腹痛。', '目前没有其他症状，饮食和喝水都正常。'],
    ['en', 'I have been constipated for three weeks with hard stools and mild bloating. No severe abdominal pain, vomiting, or blood, and I can eat and drink normally.', 'No other symptoms or warning signs. It has not suddenly worsened.'],
    ['ms', 'Perut saya kembung dan kurang selesa selepas makan sejak sebulan. Tiada sakit teruk, muntah berterusan atau pendarahan; saya masih boleh makan dan minum.', 'Tiada gejala lain atau tanda bahaya. Keadaan tidak bertambah teruk secara tiba-tiba.'],
];

$service = app(LocalVoiceInterviewService::class);
$controller = app(VoiceInterviewController::class);
$resolve = new ReflectionMethod($controller, 'resolveDepartment');
$rows = [];

foreach ($cases as [$language, $opening, $followUpAnswer]) {
    $turns = [['role' => 'patient', 'text' => $opening, 'language' => $language]];
    $context = ['age' => 35, 'gender' => 'unspecified', 'departments' => $availableDepartments];
    $result = null;

    for ($round = 0; $round < 4; $round++) {
        $result = $service->respond($turns, $context, false);
        if (($result['action'] ?? '') !== 'ask' || empty($result['question'])) break;
        $turns[] = ['role' => 'assistant', 'text' => $result['question']];
        $turns[] = ['role' => 'patient', 'text' => $followUpAnswer, 'language' => $language];
    }

    if (($result['action'] ?? '') === 'ask') {
        $result = $service->respond($turns, $context, true);
    }

    $department = $resolve->invoke($controller, (string) ($result['department'] ?? 'General'), ($result['action'] ?? '') === 'urgent');
    $rows[] = [
        'language' => $language,
        'action' => $result['action'] ?? null,
        'questions' => array_values(array_map(fn ($turn) => $turn['text'], array_filter($turns, fn ($turn) => $turn['role'] === 'assistant'))),
        'model_department' => $result['department'] ?? null,
        'ticket_department' => $department?->deptName,
        'report' => $result['report'] ?? null,
    ];
}

echo json_encode([
    'available_departments' => $availableDepartments,
    'cases' => $rows,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
