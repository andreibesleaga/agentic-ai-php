<?php

declare(strict_types=1);

/**
 * Ch01 eco-pharma-redesigner runner (port of `src/index.ts`).
 *
 *   php examples/ch01-landscape/eco-pharma-redesigner/bin/main.php
 *
 * With no GOOGLE_API_KEY / GEMINI_API_KEY set, all three agents replay
 * fixtures/analysis.json — zero network, zero cost — and the run always exits 0.
 * Set a key and the identical pipeline code calls Gemini for real, including the
 * inline base64 image part.
 *
 * This file is the edge: every environment read and every collaborator is built
 * here, so nothing under src/ touches getenv() or decides where files live.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch01\EcoPharmaRedesigner\DotEnv;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\ModelFactory;
use AgenticAi\Ch01\EcoPharmaRedesigner\Pipeline;

// The packaging photo the vision agent looks at. The TypeScript original inlines
// a 1x1 base64 pixel; a small real PNG is checked in here so the live path has
// something to describe.
const IMAGE_PATH = __DIR__ . '/../fixtures/blister_pack.png';
const FIXTURE_PATH = __DIR__ . '/../fixtures/analysis.json';

const DRUG_SPECS = 'Amoxicillin 500mg. Highly sensitive to moisture. '
    . 'Must have absolute moisture barrier. Keep below 25C.';

(new DotEnv())->load(__DIR__ . '/../.env');

$factory = new ModelFactory(FIXTURE_PATH);
$model = $factory->make();
$pipeline = new Pipeline($model);

echo "Starting Eco-Pharma Auditor Pipeline...\n";
echo '   mode: ' . ($model->isLive() ? "live ({$factory->model()})" : 'offline (canned fixture)') . "\n\n";

$image = file_get_contents(IMAGE_PATH);
if ($image === false) {
    fwrite(STDERR, 'Could not read ' . IMAGE_PATH . "\n");

    exit(1);
}

echo "Agent 1: Analyzing Image & Specs...\n";
$context = $pipeline->runVisionAgent($image, DRUG_SPECS);
echo '   -> Found: ' . implode(', ', $context->currentMaterials) . "\n";

echo "Agent 2: Generating Green Proposals...\n";
$proposals = $pipeline->runEsgAgent($context);
echo '   -> Proposed: ' . implode(', ', $proposals->materials()) . "\n";

echo "Agent 3 & 4: FDA Audit & Final Synthesis...\n";
$report = $pipeline->runAuditorAgent($context, $proposals);

echo "\nFINAL APPROVED REPORT:\n";
echo json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

exit(0);
