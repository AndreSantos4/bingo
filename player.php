<?php
// player.php - Área do Jogador
require_once 'database.php';
$db = getBingoDb(); 

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
header("Content-Type: text/html; charset=utf-8");

// Função para calcular pontos de uma cartela
function calculateCardPoints($grid, $markedNumbers, $drawnNumbers) {
    $points = 0;
    $drawnSet = array_flip($drawnNumbers);
    $markedSet = array_flip($markedNumbers);
    
    // Verificar se número está marcado E foi sorteado
    $validMarks = [];
    for ($r = 0; $r < 5; $r++) {
        $validMarks[$r] = [];
        for ($c = 0; $c < 5; $c++) {
            $num = $grid[$r][$c];
            $isValid = ($num == 0) || (isset($markedSet[$num]) && isset($drawnSet[$num]));
            $validMarks[$r][$c] = $isValid;
        }
    }
    
    // Verificar linhas
    for ($r = 0; $r < 5; $r++) {
        $complete = true;
        for ($c = 0; $c < 5; $c++) {
            if (!$validMarks[$r][$c]) {
                $complete = false;
                break;
            }
        }
        if ($complete) $points += 1;
    }
    
    // Verificar colunas
    for ($c = 0; $c < 5; $c++) {
        $complete = true;
        for ($r = 0; $r < 5; $r++) {
            if (!$validMarks[$r][$c]) {
                $complete = false;
                break;
            }
        }
        if ($complete) $points += 1;
    }
    
    // Verificar diagonal principal
    $complete = true;
    for ($i = 0; $i < 5; $i++) {
        if (!$validMarks[$i][$i]) {
            $complete = false;
            break;
        }
    }
    if ($complete) $points += 2;
    
    // Verificar diagonal secundária
    $complete = true;
    for ($i = 0; $i < 5; $i++) {
        if (!$validMarks[$i][4-$i]) {
            $complete = false;
            break;
        }
    }
    if ($complete) $points += 2;
    
    // Verificar bingo completo
    $allMarked = true;
    for ($r = 0; $r < 5; $r++) {
        for ($c = 0; $c < 5; $c++) {
            if (!$validMarks[$r][$c]) {
                $allMarked = false;
                break 2;
            }
        }
    }
    if ($allMarked) $points += 3;
    
    return $points;
}

// API do jogador
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'];

    try {
        if ($action === 'get_card') {
            $cardId = $_GET['cardId'] ?? '';
            $card = $db->getCard($cardId);
            if (!$card || !$card['assigned']) {
                echo json_encode(['ok' => false, 'msg' => 'Cartela não encontrada ou não atribuída']);
                exit;
            }
            $game = $db->getGameState($card['gameId']);
            $marks = $db->getPlayerMarks($cardId, $card['gameId'], $game['currentRound']);
            $response = [
                'ok' => true,
                'card' => $card,
                'drawnNumbers' => $game['drawnNumbers'] ?? [],
                'markedNumbers' => $marks['marked_numbers'] ?? [],
                'gameState' => $game['gameState'] ?? 'setup',
                'currentRound' => $game['currentRound'] ?? 1
            ];
            echo json_encode($response);
            exit;
        }

        if ($action === 'mark_number') {
            $cardId = $_POST['cardId'] ?? '';
            $number = intval($_POST['number'] ?? 0);
            $card = $db->getCard($cardId);
            if (!$card) {
                echo json_encode(['ok' => false, 'msg' => 'Cartela não encontrada']);
                exit;
            }
            $game = $db->getGameState($card['gameId']);
            $marks = $db->getPlayerMarks($cardId, $card['gameId'], $game['currentRound']);
            $markedNumbers = $marks['marked_numbers'] ?? [];
            
            // Toggle marca
            if (in_array($number, $markedNumbers)) {
                $markedNumbers = array_values(array_diff($markedNumbers, [$number]));
            } else {
                $markedNumbers[] = $number;
            }
            
            $points = calculateCardPoints($card['grid'], $markedNumbers, $game['drawnNumbers'] ?? []);
            $db->savePlayerMarks($cardId, $card['gameId'], $game['currentRound'], $markedNumbers, $points);
            $db->updatePlayerPoints($card['gameId'], $card['playerName'], $game['currentRound'], $points);
            echo json_encode(['ok' => true, 'markedNumbers' => $markedNumbers, 'points' => $points]);
            exit;
        }

        echo json_encode(['ok' => false, 'msg' => 'Ação desconhecida']);
        exit;

    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => 'Erro no servidor: ' . $e->getMessage()]);
        exit;
    }
}
?>

<!doctype html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>🎯 Bingo - Área do Jogador</title>
    <style>
        :root{--accent:#5b21b6;--bg:#f7fafc;--success:#10b981;--warning:#f59e0b;--danger:#ef4444}
        
        body {
            font-family: system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, var(--bg) 0%, #e0e7ff 100%);
            margin: 0;
            padding: 20px;
            color: #0f172a;
            min-height: 100vh;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .title {
            font-size: 2.5rem;
            font-weight: 900;
            background: linear-gradient(45deg, var(--accent), #06b6d4);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }
        
        .card-selector {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .input-group {
            display: flex;
            gap: 10px;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        input[type="text"] {
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 1rem;
            width: 200px;
        }
        
        input[type="text"]:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(91,33,182,0.1);
        }
        
        .btn {
            background: var(--accent);
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn:hover {
            background: #4c1d95;
            transform: translateY(-2px);
        }
        
        .game-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            display: none;
        }
        
        .game-card.active {
            display: block;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .player-info h3 {
            margin: 0 0 5px 0;
            color: var(--accent);
        }
        
        .card-id {
            font-size: 0.9rem;
            color: #64748b;
        }
        
        .points-display {
            text-align: right;
        }
        
        .points-value {
            font-size: 2rem;
            font-weight: 900;
            color: var(--success);
            margin: 0;
        }
        
        .points-label {
            font-size: 0.9rem;
            color: #64748b;
        }
        
        .bingo-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px;
            margin: 20px 0;
        }
        
        .bingo-table th {
            background: var(--accent);
            color: white;
            padding: 12px;
            text-align: center;
            font-size: 1.5rem;
            font-weight: 900;
            border-radius: 8px;
        }
        
        .bingo-table td {
            padding: 0;
        }
        
        .bingo-cell {
            width: 100%;
            height: 60px;
            border: none;
            background: #f8fafc;
            border-radius: 8px;
            font-size: 1.2rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .bingo-cell:hover {
            transform: scale(1.05);
        }
        
        .bingo-cell.free {
            background: var(--accent);
            color: white;
            cursor: not-allowed;
            font-size: 0.8rem;
        }
        
        .bingo-cell.marked {
            background: var(--success);
            color: white;
            transform: scale(0.95);
        }
        
        .bingo-cell.invalid {
            background: var(--danger);
            color: white;
        }
        
        .bingo-cell.drawn-available {
            background: #fef3c7;
            border: 2px solid var(--warning);
            animation: pulse-yellow 2s infinite;
        }
        
        @keyframes pulse-yellow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(245,158,11,0.4); }
            50% { box-shadow: 0 0 0 10px rgba(245,158,11,0); }
        }
        
        .game-status {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #f8fafc;
            border-radius: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .status-item {
            text-align: center;
        }
        
        .status-label {
            font-size: 0.8rem;
            color: #64748b;
            margin-bottom: 5px;
        }
        
        .status-value {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--accent);
        }
        
        .last-number {
            background: var(--accent);
            color: white;
            padding: 10px 15px;
            border-radius: 10px;
            font-weight: 700;
            text-align: center;
            min-width: 80px;
        }
        
        .instructions {
            background: #e0f2fe;
            border: 1px solid #0891b2;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .instructions h4 {
            margin: 0 0 10px 0;
            color: #0891b2;
        }
        
        .instructions ul {
            margin: 0;
            padding-left: 20px;
        }
        
        .instructions li {
            margin-bottom: 5px;
            color: #164e63;
        }
        
        .footer {
            text-align: center;
            margin-top: 30px;
            padding: 20px;
            color: #64748b;
        }
        
        .footer a {
            color: var(--accent);
            text-decoration: none;
        }
        
        @media (max-width: 600px) {
            .card-header {
                text-align: center;
            }
            
            .points-display {
                text-align: center;
            }
            
            .bingo-cell {
                height: 50px;
                font-size: 1rem;
            }
            
            .bingo-table th {
                font-size: 1.2rem;
                padding: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 class="title">🎯 Área do Jogador</h1>
            <p style="color:#64748b;margin:0;">Introduz o ID da tua cartela para começar a jogar</p>
        </div>

        <div class="card-selector">
            <div class="input-group">
                <input type="text" id="cardIdInput" placeholder="ID da Cartela (ex: a1b2c3d4)" maxlength="20">
                <button class="btn" id="loadCardBtn">Carregar Cartela</button>
            </div>
        </div>

        <div class="instructions">
            <h4>📋 Como Jogar</h4>
            <ul>
                <li>Introduz o ID da tua cartela (fornecido pelo administrador)</li>
                <li>Clica nos números da tua cartela quando forem sorteados</li>
                <li>Números disponíveis para marcar ficam destacados a amarelo</li>
                <li><strong>Pontuação:</strong> 1 ponto por linha/coluna, 2 pontos por diagonal, 3 pontos pelo BINGO completo</li>
                <li>O jogo tem 3 rodadas - os pontos acumulam!</li>
            </ul>
        </div>

        <div class="game-card" id="gameCard">
            <div class="card-header">
                <div class="player-info">
                    <h3 id="playerName">Jogador</h3>
                    <div class="card-id">Cartela: <span id="cardIdDisplay">—</span></div>
                </div>
                <div class="points-display">
                    <div class="points-value" id="pointsValue">0</div>
                    <div class="points-label">pontos</div>
                </div>
            </div>

            <div class="game-status">
                <div class="status-item">
                    <div class="status-label">Rodada</div>
                    <div class="status-value"><span id="currentRound">1</span>/3</div>
                </div>
                <div class="status-item">
                    <div class="status-label">Estado</div>
                    <div class="status-value" id="gameState">Aguardando</div>
                </div>
                <div class="status-item">
                    <div class="status-label">Sorteados</div>
                    <div class="status-value" id="drawnCount">0/75</div>
                </div>
                <div class="status-item">
                    <div class="status-label">Último Número</div>
                    <div class="last-number" id="lastNumber">—</div>
                </div>
            </div>

            <table class="bingo-table">
                <thead>
                    <tr>
                        <th>B</th>
                        <th>I</th>
                        <th>N</th>
                        <th>G</th>
                        <th>O</th>
                    </tr>
                </thead>
                <tbody id="bingoGrid">
                    <!-- Grid será gerado dinamicamente -->
                </tbody>
            </table>
        </div>

        <div class="footer">
            <p>🔄 Esta página atualiza automaticamente com os números sorteados</p>
            <p>
                <a href="display.php" target="_blank">📺 Ver Ecrã Público</a> | 
                <a href="admin.php">⚙️ Administração</a>
            </p>
        </div>
    </div>

    <script>
        let currentCardId = '';
        let gameData = {
            card: null,
            drawnNumbers: [],
            markedNumbers: [],
            gameState: 'setup',
            currentRound: 1
        };

        // Elementos DOM
        const cardIdInput = document.getElementById('cardIdInput');
        const loadCardBtn = document.getElementById('loadCardBtn');
        const gameCard = document.getElementById('gameCard');
        const playerName = document.getElementById('playerName');
        const cardIdDisplay = document.getElementById('cardIdDisplay');
        const pointsValue = document.getElementById('pointsValue');
        const currentRound = document.getElementById('currentRound');
        const gameState = document.getElementById('gameState');
        const drawnCount = document.getElementById('drawnCount');
        const lastNumber = document.getElementById('lastNumber');
        const bingoGrid = document.getElementById('bingoGrid');

        // API calls
        async function api(action, data = {}) {
            let url = `?action=${action}`;
            let opts = { method: 'GET' };
            if (action === 'mark_number') {
                opts = { method: 'POST', body: new URLSearchParams(data) };
            } else if (data.cardId) {
                url += `&cardId=${data.cardId}`;
            }
            const res = await fetch(url, opts);
            return await res.json();
        }

        // Carregar cartela
        async function loadCard() {
            const cardId = cardIdInput.value.trim();
            if (!cardId) {
                alert('Por favor introduz o ID da cartela');
                return;
            }

            try {
                const response = await api('get_card', { cardId });
                
                if (response.ok) {
                    currentCardId = cardId;
                    gameData = response;
                    renderCard();
                    gameCard.classList.add('active');
                    startAutoUpdate();
                } else {
                    alert(response.msg || 'Erro ao carregar cartela');
                }
            } catch (error) {
                alert('Erro de conexão');
                console.error(error);
            }
        }

        // Renderizar cartela
        function renderCard() {
            if (!gameData.card) return;

            // Atualizar cabeçalho
            playerName.textContent = gameData.card.playerName;
            cardIdDisplay.textContent = gameData.card.id.slice(0, 8);
            currentRound.textContent = gameData.currentRound;
            
            // Estado do jogo
            const stateText = gameData.gameState === 'setup' ? 'Aguardando' :
                             gameData.gameState === 'playing' ? 'Em Jogo' :
                             gameData.gameState === 'paused' ? 'Pausado' : 'Finalizado';
            gameState.textContent = stateText;

            // Números sorteados
            drawnCount.textContent = `${gameData.drawnNumbers.length}/75`;
            
            if (gameData.drawnNumbers.length > 0) {
                const last = gameData.drawnNumbers[gameData.drawnNumbers.length - 1];
                const letter = getBingoLetter(last);
                lastNumber.textContent = `${letter}-${last}`;
            } else {
                lastNumber.textContent = '—';
            }

            // Renderizar grade
            renderBingoGrid();
            
            // Calcular e mostrar pontos
            updatePoints();
        }

        // Renderizar grade do bingo
        function renderBingoGrid() {
            if (!gameData.card) return;

            bingoGrid.innerHTML = '';
            const drawnSet = new Set(gameData.drawnNumbers);
            const markedSet = new Set(gameData.markedNumbers);

            for (let r = 0; r < 5; r++) {
                const row = document.createElement('tr');
                
                for (let c = 0; c < 5; c++) {
                    const cell = document.createElement('td');
                    const button = document.createElement('button');
                    const num = gameData.card.grid[r][c];
                    
                    button.className = 'bingo-cell';
                    button.onclick = () => markNumber(num);

                    if (num === 0) {
                        // Centro grátis
                        button.textContent = 'GRÁTIS';
                        button.classList.add('free');
                        button.onclick = null;
                    } else {
                        button.textContent = num;
                        
                        const isDrawn = drawnSet.has(num);
                        const isMarked = markedSet.has(num);

                        if (isMarked) {
                            if (isDrawn) {
                                button.classList.add('marked');
                            } else {
                                button.classList.add('invalid');
                            }
                        } else if (isDrawn) {
                            button.classList.add('drawn-available');
                        }
                    }
                    
                    cell.appendChild(button);
                    row.appendChild(cell);
                }
                
                bingoGrid.appendChild(row);
            }
        }

        // Marcar/desmarcar número
        async function markNumber(number) {
            if (number === 0) return; // Não pode marcar o centro

            try {
                const response = await api('mark_number', {
                    cardId: currentCardId,
                    number: number
                });

                if (response.ok) {
                    gameData.markedNumbers = response.markedNumbers;
                    renderBingoGrid();
                    updatePoints();
                }
            } catch (error) {
                console.error('Erro ao marcar número:', error);
            }
        }

        // Atualizar pontos
        function updatePoints() {
            if (!gameData.card) return;

            const points = calculatePoints();
            pointsValue.textContent = points;
        }

        // Calcular pontos da cartela
        function calculatePoints() {
            if (!gameData.card) return 0;

            const grid = gameData.card.grid;
            const drawnSet = new Set(gameData.drawnNumbers);
            const markedSet = new Set(gameData.markedNumbers);
            let points = 0;

            // Verificar se número está marcado E foi sorteado
            const validMarks = [];
            for (let r = 0; r < 5; r++) {
                validMarks[r] = [];
                for (let c = 0; c < 5; c++) {
                    const num = grid[r][c];
                    const isValid = (num === 0) || (markedSet.has(num) && drawnSet.has(num));
                    validMarks[r][c] = isValid;
                }
            }

            // Verificar linhas
            for (let r = 0; r < 5; r++) {
                let complete = true;
                for (let c = 0; c < 5; c++) {
                    if (!validMarks[r][c]) {
                        complete = false;
                        break;
                    }
                }
                if (complete) points += 1;
            }

            // Verificar colunas
            for (let c = 0; c < 5; c++) {
                let complete = true;
                for (let r = 0; r < 5; r++) {
                    if (!validMarks[r][c]) {
                        complete = false;
                        break;
                    }
                }
                if (complete) points += 1;
            }

            // Verificar diagonais
            let diagonal1 = true, diagonal2 = true;
            for (let i = 0; i < 5; i++) {
                if (!validMarks[i][i]) diagonal1 = false;
                if (!validMarks[i][4-i]) diagonal2 = false;
            }
            if (diagonal1) points += 2;
            if (diagonal2) points += 2;

            // Verificar bingo completo
            let allMarked = true;
            for (let r = 0; r < 5; r++) {
                for (let c = 0; c < 5; c++) {
                    if (!validMarks[r][c]) {
                        allMarked = false;
                        break;
                    }
                }
                if (!allMarked) break;
            }
            if (allMarked) points += 3;

            return points;
        }

        // Obter letra BINGO
        function getBingoLetter(number) {
            if (number >= 1 && number <= 15) return 'B';
            if (number >= 16 && number <= 30) return 'I';
            if (number >= 31 && number <= 45) return 'N';
            if (number >= 46 && number <= 60) return 'G';
            if (number >= 61 && number <= 75) return 'O';
            return '';
        }

        // Atualização automática
        async function updateGameState() {
            if (!currentCardId) return;

            try {
                const response = await api('get_card', { cardId: currentCardId });
                if (response.ok) {
                    gameData = response;
                    renderCard();
                }
            } catch (error) {
                console.error('Erro na atualização automática:', error);
            }
        }

        function startAutoUpdate() {
            setInterval(updateGameState, 3000); // Atualizar a cada 3 segundos
        }

        // Event listeners
        loadCardBtn.addEventListener('click', loadCard);
        
        cardIdInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                loadCard();
            }
        });

        // Verificar se há ID na URL
        const urlParams = new URLSearchParams(window.location.search);
        const cardIdFromUrl = urlParams.get('card');
        if (cardIdFromUrl) {
            cardIdInput.value = cardIdFromUrl;
            loadCard();
        }
    </script>
</body>
</html>