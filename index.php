<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use XtUmlCompiler\Diagnostic\CompilerException;
use XtUmlCompiler\Generation\PhpGenerator;
use XtUmlCompiler\Input\JsonModelLoader;
use XtUmlCompiler\Validation\ModelValidator;

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method not allowed.');
}

$escape = static fn(string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$examplePath = dirname(__DIR__) . '/examples/model.json';
$exampleJson = file_get_contents($examplePath);
if ($exampleJson === false) {
    throw new RuntimeException('Could not load the bundled JSON example.');
}

$inputJson = $exampleJson;
$generatedFiles = [];
$errorMessage = null;
$wasSubmitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

if ($wasSubmitted) {
    $postedJson = $_POST['model_json'] ?? null;
    if (!is_string($postedJson)) {
        $errorMessage = 'Masukan JSON tidak valid.';
    } elseif (strlen($postedJson) > 1_000_000) {
        $inputJson = $postedJson;
        $errorMessage = 'Ukuran JSON melebihi batas demo (1 MB).';
    } else {
        $inputJson = $postedJson;

        try {
            $loader = new JsonModelLoader();
            $validator = new ModelValidator();
            $generator = new PhpGenerator();

            $model = $loader->loadFromJson($inputJson);
            $validator->validate($model);
            $generatedFiles = $generator->generate($model);
        } catch (CompilerException $exception) {
            $errorMessage = $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1020">
    <title>xtUML → PHP Compiler Demo</title>
    <link rel="stylesheet" href="assets/app.css">
    <script src="assets/app.js" defer></script>
</head>
<body>
    <div class="page-shell">
        <header class="topbar">
            <a class="brand" href="./" aria-label="xtUML Compiler home">
                <span class="brand-mark" aria-hidden="true"><span>x</span><i>→</i><b>p</b></span>
                <span class="brand-copy">
                    <strong>Model Compiler</strong>
                    <small>xtUML <span>to</span> PHP</small>
                </span>
            </a>
            <div class="topbar-meta">
                <span class="runtime-dot" aria-hidden="true"></span>
                <span>LOCAL DEMO</span>
                <span class="topbar-divider"></span>
                <span class="runtime-version">PHP 8.1+</span>
            </div>
        </header>

        <main>
            <section class="intro">
                <div class="intro-copy">
                    <p class="eyebrow"><span class="eyebrow-line"></span> MODEL TRANSLATION WORKSPACE</p>
                    <h1>Dari model ke kode,<br><em>tanpa kehilangan alur.</em></h1>
                    <p class="intro-description">
                        Masukkan model JSON, validasi strukturnya, tinjau kode PHP, dan jelajahi diagram UML yang dihasilkan.
                    </p>
                </div>
                <div class="flow-card" aria-label="Alur compiler">
                    <div class="flow-node">
                        <span class="flow-icon flow-json">{ }</span>
                        <span><strong>Model</strong><small>JSON input</small></span>
                    </div>
                    <span class="flow-connector" aria-hidden="true"><i></i></span>
                    <div class="flow-node">
                        <span class="flow-icon flow-compiler">ƒ</span>
                        <span><strong>Compiler</strong><small>Validate · Generate</small></span>
                    </div>
                    <span class="flow-connector" aria-hidden="true"><i></i></span>
                    <div class="flow-node">
                        <span class="flow-icon flow-php">PHP</span>
                        <span><strong>Source</strong><small>Ready to inspect</small></span>
                    </div>
                </div>
            </section>

            <section class="workspace" aria-label="Demo compiler JSON ke PHP">
                <form method="post" class="editor-panel" id="compiler-form">
                    <div class="panel-heading">
                        <div class="panel-title">
                            <span class="step-number">01</span>
                            <div>
                                <h2>Model source</h2>
                                <p>Domain, enum, class, asosiasi, dan operasi</p>
                            </div>
                        </div>
                        <span class="file-chip"><span class="file-dot json-dot"></span> model.json</span>
                    </div>

                    <?php if ($errorMessage !== null): ?>
                        <div class="alert" role="alert">
                            <span class="alert-icon" aria-hidden="true">!</span>
                            <span><?= $escape($errorMessage) ?></span>
                        </div>
                    <?php elseif ($wasSubmitted): ?>
                        <div class="success-note" role="status">
                            <span class="success-check" aria-hidden="true">✓</span>
                            <?= count($generatedFiles) ?> file PHP berhasil dibuat untuk pratinjau.
                        </div>
                    <?php endif; ?>

                    <label class="sr-only" for="model-json">JSON model</label>
                    <div class="editor-wrap">
                        <div class="editor-gutter" aria-hidden="true"><span>JSON</span><span id="line-count">1 baris</span></div>
                        <textarea
                            id="model-json"
                            name="model_json"
                            spellcheck="false"
                            autocapitalize="off"
                            autocomplete="off"
                            aria-describedby="input-hint"
                            required
                        ><?= $escape($inputJson) ?></textarea>
                    </div>

                    <div class="editor-footer">
                        <p id="input-hint"><span class="hint-dot"></span> Tipe dasar &amp; enum · asosiasi 2+ participant · operasi berupa stub</p>
                        <div class="editor-actions">
                            <button class="button button-quiet" type="button" id="format-json">Rapikan JSON</button>
                            <button class="button button-primary" type="submit">
                                <span>Generate PHP</span><span class="button-arrow" aria-hidden="true">→</span>
                            </button>
                        </div>
                    </div>
                    <button
                        class="load-example"
                        type="button"
                        data-load-example
                        data-example="<?= $escape($exampleJson) ?>"
                    >Muat contoh awal <span aria-hidden="true">↗</span></button>
                    <div class="sr-only" id="editor-announcement" aria-live="polite"></div>
                </form>

                <section class="output-panel" aria-labelledby="output-heading">
                    <div class="panel-heading output-heading">
                        <div class="panel-title">
                            <span class="step-number step-number-output">02</span>
                            <div>
                                <h2 id="output-heading">PHP output</h2>
                                <p><?= $generatedFiles === [] ? 'Hasil generasi akan tampil di sini' : count($generatedFiles) . ' file siap ditinjau' ?></p>
                            </div>
                        </div>
                        <?php if ($generatedFiles !== []): ?>
                            <span class="generated-badge"><span></span> GENERATED</span>
                        <?php else: ?>
                            <span class="file-chip"><span class="file-dot php-dot"></span> .php</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($generatedFiles !== []): ?>
                        <div class="output-toolbar">
                            <label class="sr-only" for="output-select">Pilih file PHP</label>
                            <select id="output-select">
                                <?php foreach ($generatedFiles as $relativePath => $_source): ?>
                                    <?php $displayPath = str_replace('\\', '/', $relativePath); ?>
                                    <option value="<?= $escape($displayPath) ?>"><?= $escape($displayPath) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="output-actions">
                                <button class="icon-button" id="copy-output" type="button" aria-label="Salin kode PHP">
                                    <svg viewBox="0 0 20 20" aria-hidden="true"><rect x="7" y="6" width="9" height="11" rx="1.5"></rect><path d="M13 6V4.5A1.5 1.5 0 0 0 11.5 3h-7A1.5 1.5 0 0 0 3 4.5v9A1.5 1.5 0 0 0 4.5 15H7"></path></svg>
                                    <span>Salin</span>
                                </button>
                                <button class="icon-button icon-button-download" id="download-output" type="button">
                                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3v9m0 0 3.5-3.5M10 12 6.5 8.5M4 14v2.5A.5.5 0 0 0 4.5 17h11a.5.5 0 0 0 .5-.5V14"></path></svg>
                                    <span>Unduh</span>
                                </button>
                            </div>
                        </div>
                        <div class="code-views" id="code-views">
                            <?php foreach ($generatedFiles as $relativePath => $source): ?>
                                <?php $displayPath = str_replace('\\', '/', $relativePath); ?>
                                <article class="code-view" data-output-panel data-filename="<?= $escape($displayPath) ?>">
                                    <pre><code><?= $escape($source) ?></code></pre>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <div class="output-status" id="output-announcement" aria-live="polite">
                            <span class="status-ready"><i></i> Validated &amp; generated</span>
                            <span><span id="copy-feedback"></span> UTF-8 <b>·</b> PHP</span>
                            <span>Unduh <code>ModelVisualization.php</code>, lalu jalankan dengan PHP untuk membuat diagram SVG.</span>
                        </div>
                    <?php else: ?>
                        <div class="empty-output">
                            <div class="empty-orbit orbit-one"></div>
                            <div class="empty-orbit orbit-two"></div>
                            <div class="empty-code-mark"><span>&lt;</span><i>/</i><b>&gt;</b></div>
                            <strong>Ruang untuk kode Anda</strong>
                            <p>Jalankan compiler untuk melihat hasil transformasi model.</p>
                            <span class="empty-hint"><kbd>JSON</kbd><b>→</b><kbd>PHP</kbd></span>
                        </div>
                    <?php endif; ?>
                </section>
            </section>

            <section class="visualization" aria-labelledby="visualization-heading">
                <div class="visualization-heading">
                    <div>
                        <p class="eyebrow"><span class="eyebrow-line"></span> MODEL MAP</p>
                        <h2 id="visualization-heading">Visualisasi model</h2>
                        <p>Diagram mengikuti JSON yang sedang diedit.</p>
                    </div>
                    <div class="visualization-meta">
                        <span class="model-summary" id="model-summary"></span>
                        <span class="visualization-status" id="visualization-status" role="status">Memuat model…</span>
                    </div>
                </div>
                <div class="diagram-grid">
                    <section class="diagram-panel" aria-labelledby="class-diagram-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="class-diagram-heading">Class diagram</h3>
                                <p id="class-diagram-summary">Kelas, atribut, tipe, dan relasi</p>
                            </div>
                            <span class="diagram-tag">UML</span>
                        </div>
                        <div class="class-diagram" id="class-diagram"></div>
                    </section>
                    <section class="diagram-panel" aria-labelledby="state-diagram-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="state-diagram-heading">State Machine Diagram</h3>
                                <p id="state-diagram-summary">State dan transisi</p>
                            </div>
                            <span class="diagram-tag">STATE</span>
                        </div>
                        <div class="state-diagrams" id="state-diagrams"></div>
                    </section>
                </div>
                <div class="extra-diagram-grid">
                    <section class="diagram-panel" aria-labelledby="use-case-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="use-case-heading">Use Case Diagram</h3>
                                <p id="use-case-summary">Aktor dan tujuan sistem</p>
                            </div>
                            <span class="diagram-tag">USE CASE</span>
                        </div>
                        <div class="diagram-collection" id="use-case-diagrams"></div>
                    </section>
                    <section class="diagram-panel" aria-labelledby="activity-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="activity-heading">Activity Diagram</h3>
                                <p id="activity-summary">Alur kerja dan keputusan</p>
                            </div>
                            <span class="diagram-tag">ACTIVITY</span>
                        </div>
                        <div class="diagram-collection" id="activity-diagrams"></div>
                    </section>
                    <section class="diagram-panel" aria-labelledby="sequence-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="sequence-heading">Sequence Diagram</h3>
                                <p id="sequence-summary">Urutan pesan antar participant</p>
                            </div>
                            <span class="diagram-tag">SEQUENCE</span>
                        </div>
                        <div class="diagram-collection" id="sequence-diagrams"></div>
                    </section>
                    <section class="diagram-panel" aria-labelledby="communication-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="communication-heading">Communication Diagram</h3>
                                <p id="communication-summary">Hubungan participant dan pesan bernomor</p>
                            </div>
                            <span class="diagram-tag">COMMUNICATION</span>
                        </div>
                        <div class="diagram-collection" id="communication-diagrams"></div>
                    </section>
                    <section class="diagram-panel" aria-labelledby="overview-heading">
                        <div class="diagram-panel-heading">
                            <div>
                                <h3 id="overview-heading">Interaction Overview Diagram</h3>
                                <p id="overview-summary">Alur yang merangkai interaksi</p>
                            </div>
                            <span class="diagram-tag">INTERACTION</span>
                        </div>
                        <div class="diagram-collection" id="interaction-overview-diagrams"></div>
                    </section>
                </div>
            </section>

            <section class="capabilities" aria-label="Cakupan demo">
                <div class="capability">
                    <span class="capability-icon icon-validate">D</span>
                    <span><strong>Tipe data</strong><small>String, boolean, angka, enum</small></span>
                </div>
                <div class="capability">
                    <span class="capability-icon icon-types">ƒ</span>
                    <span><strong>Class diagram</strong><small>Atribut, pewarisan, dan relasi</small></span>
                </div>
                <div class="capability">
                    <span class="capability-icon icon-private">Rᵢ</span>
                    <span><strong>State machine</strong><small>State dan transisi tervalidasi</small></span>
                </div>
                <div class="capability">
                    <span class="capability-icon icon-private">⌑</span>
                    <span><strong>Privasi lokal</strong><small>Preview dibuat di memori</small></span>
                </div>
            </section>
        </main>

        <footer class="page-footer">
            <span>xtUML Compiler <b>·</b> MVP demo</span>
            <span>Model JSON → PHP source</span>
        </footer>
    </div>
</body>
</html>
