<?php
// admin.php - Painel de Administração do Bingo
require_once 'database.php';
$db = getBingoDb();

// Proteção admin (mantém igual)
session_start();
header("Content-Type: text/html; charset=utf-8");

// MOVER logout para o topo!
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

// Se for chamada AJAX e não autenticado, retorna JSON de erro
if (isset($_GET['action']) && (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true)) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => 'Sessão expirada. Faça login novamente.']);
    exit;
}

if (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true) {
    if (isset($_POST['admin_password']) && $_POST['admin_password'] === 'admin123') {
        $_SESSION['admin'] = true;
    } else {
        ?>
        <!doctype html>
        <html lang="pt-PT">
        <head>
            <meta charset="utf-8">
            <title>Login Admin - Bingo</title>
            <style>
                body{font-family:system-ui;display:flex;justify-content:center;align-items:center;height:100vh;margin:0;background:#f7fafc}
                .card{background:#fff;padding:32px;border-radius:12px;box-shadow:0 6px 18px rgba(15,23,42,0.06);width:300px}
                input{width:100%;padding:12px;border:1px solid #e6e6e6;border-radius:6px;margin:8px 0}
                button{background:#5b21b6;color:#fff;padding:12px 24px;border-radius:8px;border:none;cursor:pointer;width:100%}
            </style>
        </head>
        <body>
            <div class="card">
                <h2>Login Administrador</h2>
                <form method="post">
                    <input type="password" name="admin_password" placeholder="Password de Admin" required>
                    <button type="submit">Entrar</button>
                </form>
                <p style="font-size:12px;color:#666;margin-top:16px">Password padrão: admin123</p>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// --- Helpers PHP ---
function sample_range($min, $max, $count) {
    $pool = range($min, $max);
    shuffle($pool);
    $slice = array_slice($pool, 0, $count);
    sort($slice);
    return $slice;
}

function generate_card() {
    $B = sample_range(1,15,5);
    $I = sample_range(16,30,5);
    $N = sample_range(31,45,4);
    $G = sample_range(46,60,5);
    $O = sample_range(61,75,5);

    $grid = [];
    for ($r = 0; $r < 5; $r++) {
        $row = [];
        $row[] = $B[$r];
        $row[] = $I[$r];
        if ($r == 2) {
            $row[] = 0; // FREE
        } else {
            $nIndex = ($r < 2) ? $r : $r-1;
            $row[] = $N[$nIndex];
        }
        $row[] = $G[$r];
        $row[] = $O[$r];
        $grid[] = $row;
    }
    return $grid;
}

function card_key($grid) {
    return implode(',', array_map(function($v){ return $v; }, array_merge(...$grid)));
}

function generate_unique_cards($count, $maxAttempts = 20000) {
    $set = [];
    $out = [];
    $attempts = 0;
    while (count($out) < $count && $attempts < $maxAttempts) {
        $attempts++;
        $grid = generate_card();
        $key = card_key($grid);
        if (!isset($set[$key])) {
            $set[$key] = true;
            $out[] = $grid;
        }
    }
    return $out;
}

function shuffle_range($min, $max) {
    $arr = range($min, $max);
    shuffle($arr);
    return $arr;
}

// Inicializar estado do jogo
if (!isset($_SESSION['bingo_game'])) {
    $_SESSION['bingo_game'] = [
        'cards' => [],
        'players' => [],
        'drawOrder' => shuffle_range(1,75),
        'drawnNumbers' => [],
        'gameState' => 'setup', // setup, playing, paused, finished
        'currentRound' => 1,
        'maxRounds' => 3
    ];
}

// API AJAX
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'];

    if ($action === 'generate_cards') {
        $numCards = isset($_POST['numCards']) ? intval($_POST['numCards']) : 6;
        $numCards = max(1, min(50, $numCards));
        $game = $db->getCurrentGame();
        $cards = [];
        for ($i = 0; $i < $numCards; $i++) {
            $grid = generate_card();
            $cardId = bin2hex(random_bytes(4));
            $db->saveCard($game['id'], $cardId, $grid);
            $cards[] = [
                'id' => $cardId,
                'grid' => $grid,
                'playerName' => '',
                'assigned' => false
            ];
        }
        echo json_encode(['ok' => true, 'cards' => $db->getGameCards($game['id'])]);
        exit;
    }

    if ($action === 'assign_card') {
        $cardId = $_POST['cardId'] ?? '';
        $playerName = trim($_POST['playerName'] ?? '');
        if (!$playerName) {
            echo json_encode(['ok' => false, 'msg' => 'Nome do jogador obrigatório']);
            exit;
        }
        $card = $db->getCard($cardId);
        if (!$card) {
            echo json_encode(['ok' => false, 'msg' => 'Cartela não encontrada']);
            exit;
        }
        $db->assignCard($card['gameId'], $cardId, $playerName);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'draw_number') {
        $game = $db->getCurrentGame();
        if ($game['game_state'] !== 'playing') {
            echo json_encode(['ok' => false, 'msg' => 'Jogo não está em execução']);
            exit;
        }
        $number = $db->drawNextNumber($game['id']);
        if ($number === false) {
            echo json_encode(['ok' => false, 'msg' => 'Todos os números já foram sorteados']);
            exit;
        }
        echo json_encode(['ok' => true, 'number' => $number, 'allDrawn' => json_decode($db->getGameById($game['id'])['drawn_numbers'], true)]);
        exit;
    }

    if ($action === 'get_state') {
        $game = $db->getCurrentGame();
        $state = $db->getGameState($game['id']);
        echo json_encode(['ok' => true, 'state' => $state]);
        exit;
    }

    if ($action === 'start_game') {
        $game = $db->getCurrentGame();
        $db->updateGameState($game['id'], 'playing');
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'pause_game') {
        $game = $db->getCurrentGame();
        $db->updateGameState($game['id'], 'paused');
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'reset_game') {
        $game = $db->getCurrentGame();
        $db->resetRound($game['id']);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'next_round') {
        $game = $db->getCurrentGame();
        $db->nextRound($game['id']);
        echo json_encode(['ok' => true]);
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Ação desconhecida']);
    exit;
}
?>

<!doctype html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Admin Bingo - Painel de Controlo</title>
    <style>
        :root{--accent:#5b21b6;--bg:#f7fafc;--success:#10b981;--warning:#f59e0b;--danger:#ef4444}
        body{font-family:system-ui,-apple-system,sans-serif;background:var(--bg);margin:0;padding:20px;color:#0f172a}
        .container{max-width:1200px;margin:0 auto}
        .header{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px}
        .card{background:#fff;border-radius:12px;padding:20px;box-shadow:0 6px 18px rgba(15,23,42,0.06);margin-bottom:20px}
        .btn{background:var(--accent);color:#fff;padding:10px 16px;border-radius:8px;border:none;cursor:pointer;margin:4px}
        .btn.success{background:var(--success)}
        .btn.warning{background:var(--warning)}
        .btn.danger{background:var(--danger)}
        .btn:disabled{opacity:0.5;cursor:not-allowed}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}
        .status{display:inline-block;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600}
        .status.setup{background:#e0e7ff;color:#3730a3}
        .status.playing{background:#dcfce7;color:#166534}
        .status.paused{background:#fef3c7;color:#92400e}
        .number-display{font-size:48px;font-weight:800;text-align:center;color:var(--accent);background:#f8fafc;padding:20px;border-radius:12px}
        .drawn-numbers{display:flex;flex-wrap:wrap;gap:8px;max-height:200px;overflow-y:auto}
        .number-ball{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;background:#e0e7ff;color:#3730a3}
        .bingo-card-small{border:1px solid #e5e7eb;border-radius:8px;padding:8px}
        .bingo-table{width:100%;border-collapse:collapse}
        .bingo-table td{text-align:center;padding:4px;font-size:12px;border:1px solid #e5e7eb}
        input[type="text"], input[type="number"]{padding:8px;border:1px solid #e5e7eb;border-radius:6px;margin:4px}
        .player-list{max-height:300px;overflow-y:auto}
        .quick-links{position:fixed;top:20px;right:20px;background:#fff;padding:16px;border-radius:12px;box-shadow:0 6px 18px rgba(15,23,42,0.06)}
        .quick-links a{display:block;margin:8px 0;color:var(--accent);text-decoration:none}
        .round-indicator{background:var(--accent);color:white;padding:8px 16px;border-radius:20px;font-weight:600}
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎱 Painel de Administração do Bingo</h1>
            <div class="round-indicator">Rodada <span id="currentRound">1</span>/3</div>
        </div>

        <div class="quick-links">
            <strong>Links Rápidos:</strong>
            <a href="display.php" target="_blank">📺 Ecrã Público</a>
            <a href="player.php" target="_blank">🎯 Área do Jogador</a>
            <a href="?logout=1">🚪 Sair</a>
        </div>

        <!-- Controlo do Jogo -->
        <div class="card">
            <h3>🎮 Controlo do Jogo</h3>
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
                <div>Estado: <span class="status setup" id="gameStatus">Configuração</span></div>
                <button class="btn success" id="btnStart">▶️ Iniciar Jogo</button>
                <button class="btn warning" id="btnPause">⏸️ Pausar</button>
                <button class="btn" id="btnDraw">🎲 Sortear Número</button>
                <button class="btn danger" id="btnReset">🔄 Reiniciar Rodada</button>
                <button class="btn" id="btnNextRound">⏭️ Próxima Rodada</button>
            </div>
            
            <div style="margin-top:16px">
                <div class="number-display" id="lastNumber">—</div>
                <div style="text-align:center;margin-top:8px">
                    <span id="drawnCount">0</span>/75 números sorteados
                </div>
            </div>
        </div>

        <div class="grid">
            <!-- Geração de Cartelas -->
            <div class="card">
                <h3>📋 Geração de Cartelas</h3>
                <div style="display:flex;gap:8px;align-items:center;margin-bottom:16px">
                    <input type="number" id="numCards" value="6" min="1" max="50" style="width:80px">
                    <button class="btn" id="btnGenerate">Gerar Cartelas</button>
                </div>
                
                <div id="cardsList">
                    <p style="color:#666">Gere cartelas para começar</p>
                </div>
            </div>

            <!-- Números Sorteados -->
            <div class="card">
                <h3>🔢 Números Sorteados</h3>
                <div class="drawn-numbers" id="drawnNumbers">
                    <p style="color:#666">Nenhum número sorteado ainda</p>
                </div>
            </div>
        </div>

        <!-- Lista de Jogadores -->
        <div class="card">
            <h3>👥 Jogadores e Pontuações</h3>
            <div class="player-list" id="playersList">
                <p style="color:#666">Nenhum jogador registado ainda</p>
            </div>
        </div>
    </div>

    <script>
        let gameState = {
            cards: [],
            players: {},
            drawnNumbers: [],
            gameState: 'setup',
            currentRound: 1
        };

        // Elementos DOM
        const btnStart = document.getElementById('btnStart');
        const btnPause = document.getElementById('btnPause');
        const btnDraw = document.getElementById('btnDraw');
        const btnReset = document.getElementById('btnReset');
        const btnNextRound = document.getElementById('btnNextRound');
        const btnGenerate = document.getElementById('btnGenerate');

        // API calls
        async function api(action, data = {}) {
            const opts = { method: data && Object.keys(data).length ? 'POST' : 'GET' };
            if (opts.method === 'POST') {
                opts.body = new URLSearchParams(data);
            }
            const res = await fetch('?action=' + action, opts);
            return await res.json();
        }

        // Atualizar estado
        async function updateState() {
            const response = await api('get_state');
            if (response.ok) {
                gameState = response.state;
                renderAll();
            }
        }

        // Renderizar tudo
        function renderAll() {
            renderGameStatus();
            renderCards();
            renderDrawnNumbers();
            renderPlayers();
            updateButtons();
        }

        function renderGameStatus() {
            const status = document.getElementById('gameStatus');
            const round = document.getElementById('currentRound');
            const lastNumber = document.getElementById('lastNumber');
            const drawnCount = document.getElementById('drawnCount');

            status.textContent = gameState.gameState === 'setup' ? 'Configuração' :
                               gameState.gameState === 'playing' ? 'Em Jogo' :
                               gameState.gameState === 'paused' ? 'Pausado' : 'Finalizado';
            status.className = `status ${gameState.gameState}`;
            
            round.textContent = gameState.currentRound;
            
            if (gameState.drawnNumbers && gameState.drawnNumbers.length > 0) {
                const last = gameState.drawnNumbers[gameState.drawnNumbers.length - 1];
                lastNumber.textContent = last;
            } else {
                lastNumber.textContent = '—';
            }
            
            drawnCount.textContent = gameState.drawnNumbers ? gameState.drawnNumbers.length : 0;
        }

        // Guardar valor e foco antes do render
let lastInputId = null;
let lastInputValue = '';

function renderCards() {
    const container = document.getElementById('cardsList');

    if (!gameState.cards || gameState.cards.length === 0) {
        container.innerHTML = '<p style="color:#666">Gere cartelas para começar</p>';
        return;
    }

    let html = '';
    gameState.cards.forEach(card => {
        const assigned = card.assigned ? 'success' : 'warning';
        const playerName = card.playerName || 'Não atribuída';

        html += `
            <div style="border:1px solid #e5e7eb;border-radius:8px;padding:12px;margin:8px 0">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
                    <strong>Cartela ${card.id.slice(0,6)}</strong>
                    <span class="status ${assigned}">${playerName}</span>
                </div>
                ${!card.assigned ? `
                    <div style="display:flex;gap:8px">
                        <input type="text" placeholder="Nome do jogador" id="player_${card.id}" style="flex:1" value="${card.id === lastInputId ? lastInputValue : ''}">
                        <button class="btn" type="button" onclick="assignCard('${card.id}')">Atribuir</button>
                    </div>
                ` : ''}
            </div>
        `;
    });

    container.innerHTML = html;

    // Restaurar foco se aplicável
    if (lastInputId) {
        const input = document.getElementById(`player_${lastInputId}`);
        if (input) {
            input.focus();
            input.setSelectionRange(input.value.length, input.value.length);
        }
    }
}

// Modifica assignCard para guardar valor e id antes do update
async function assignCard(cardId) {
    const input = document.getElementById(`player_${cardId}`);
    const playerName = input.value.trim();
    if (!playerName) {
        alert('Por favor introduz o nome do jogador');
        input.focus();
        return;
    }

    // Guardar id e valor antes do update
    lastInputId = cardId;
    lastInputValue = playerName;

    const response = await api('assign_card', { cardId, playerName });
    if (response.ok) {
        // Limpar cache se atribuição for bem sucedida
        lastInputId = null;
        lastInputValue = '';
        await updateState();
    } else {
        alert(response.msg);
        input.focus();
    }
}

        function renderDrawnNumbers() {
            const container = document.getElementById('drawnNumbers');
            
            if (!gameState.drawnNumbers || gameState.drawnNumbers.length === 0) {
                container.innerHTML = '<p style="color:#666">Nenhum número sorteado ainda</p>';
                return;
            }

            let html = '';
            gameState.drawnNumbers.forEach(num => {
                const letter = num <= 15 ? 'B' : num <= 30 ? 'I' : num <= 45 ? 'N' : num <= 60 ? 'G' : 'O';
                html += `<div class="number-ball" title="${letter}-${num}">${num}</div>`;
            });
            
            container.innerHTML = html;
        }

        function renderPlayers() {
            const container = document.getElementById('playersList');
            
            if (!gameState.players || Object.keys(gameState.players).length === 0) {
                container.innerHTML = '<p style="color:#666">Nenhum jogador registado ainda</p>';
                return;
            }

            let html = '<table style="width:100%;border-collapse:collapse">';
            html += '<tr><th style="text-align:left;padding:8px;border-bottom:1px solid #e5e7eb">Jogador</th><th style="padding:8px;border-bottom:1px solid #e5e7eb">R1</th><th style="padding:8px;border-bottom:1px solid #e5e7eb">R2</th><th style="padding:8px;border-bottom:1px solid #e5e7eb">R3</th><th style="padding:8px;border-bottom:1px solid #e5e7eb">Total</th></tr>';
            
            Object.values(gameState.players).forEach(player => {
                html += `
                    <tr>
                        <td style="padding:8px;border-bottom:1px solid #f3f4f6">${player.name}</td>
                        <td style="padding:8px;text-align:center;border-bottom:1px solid #f3f4f6">${player.roundPoints[0]}</td>
                        <td style="padding:8px;text-align:center;border-bottom:1px solid #f3f4f6">${player.roundPoints[1]}</td>
                        <td style="padding:8px;text-align:center;border-bottom:1px solid #f3f4f6">${player.roundPoints[2]}</td>
                        <td style="padding:8px;text-align:center;font-weight:600;border-bottom:1px solid #f3f4f6">${player.totalPoints}</td>
                    </tr>
                `;
            });
            
            html += '</table>';
            container.innerHTML = html;
        }

        function updateButtons() {
            const isPlaying = gameState.gameState === 'playing';
            const isPaused = gameState.gameState === 'paused';
            const isSetup = gameState.gameState === 'setup';

            btnStart.disabled = isPlaying;
            btnPause.disabled = !isPlaying;
            btnDraw.disabled = !isPlaying;
            btnReset.disabled = false;
            btnNextRound.disabled = gameState.currentRound >= 3;
        }

        // Funções dos botões
        btnGenerate.addEventListener('click', async () => {
            const numCards = document.getElementById('numCards').value;
            const response = await api('generate_cards', { numCards });
            if (response.ok) {
                await updateState();
            }
        });

        btnStart.addEventListener('click', async () => {
            await api('start_game');
            await updateState();
        });

        btnPause.addEventListener('click', async () => {
            await api('pause_game');
            await updateState();
        });

        btnDraw.addEventListener('click', async () => {
            const response = await api('draw_number');
            if (response.ok) {
                await updateState();
            } else {
                alert(response.msg);
            }
        });

        btnReset.addEventListener('click', async () => {
            if (confirm('Tens a certeza que queres reiniciar esta rodada?')) {
                await api('reset_game');
                await updateState();
            }
        });

        btnNextRound.addEventListener('click', async () => {
            if (confirm('Avançar para a próxima rodada?')) {
                await api('next_round');
                await updateState();
            }
        });

        // Atribuir cartela a jogador
        async function assignCard(cardId) {
            const input = document.getElementById(`player_${cardId}`);
            const playerName = input.value.trim();
            if (!playerName) {
                alert('Por favor introduz o nome do jogador');
                input.focus(); // Mantém o foco
                return;
            }

            // Guardar id e valor antes do update
    lastInputId = cardId;
    lastInputValue = playerName;

    const response = await api('assign_card', { cardId, playerName });
    if (response.ok) {
        // Limpar cache se atribuição for bem sucedida
        lastInputId = null;
        lastInputValue = '';
        await updateState();
    } else {
        alert(response.msg);
        input.focus(); // Mantém o foco se falhar
    }
        }

        // Atualizar estado automaticamente, mas só se nenhum input de nome estiver focado
        setInterval(() => {
    // Verifica se algum input de nome de jogador está focado
    const active = document.activeElement;
    if (active && active.id && active.id.startsWith('player_')) {
        // Não atualiza enquanto o utilizador está a escrever
        return;
    }
    updateState();
}, 2000);

        // Inicializar
        updateState();
    </script>
</body>
</html>