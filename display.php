<?php
require_once 'database.php';
$db = getBingoDb(); 

if (isset($_GET['action']) && $_GET['action'] === 'get_public_state') {
    header('Content-Type: application/json; charset=utf-8');
    $game = $db->getCurrentGame();
    $state = $db->getGameState($game['id']);
    $publicData = [
        'drawnNumbers' => $state['drawnNumbers'] ?? [],
        'gameState' => $state['gameState'] ?? 'setup',
        'currentRound' => $state['currentRound'] ?? 1,
        'maxRounds' => $state['maxRounds'] ?? 3,
        'totalPlayers' => count($state['players'] ?? [])
    ];
    echo json_encode(['ok' => true, 'state' => $publicData]);
    exit;
}
?>

<!doctype html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>🎱 Bingo - Ecrã Público</title>
    <style>
        :root{--accent:#5b21b6;--bg:#0f172a;--text:#f8fafc;--card-bg:#1e293b}
        
        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: var(--text);
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            text-align: center;
            margin-bottom: 40px;
            padding: 20px 0;
        }
        
        .title {
            font-size: clamp(2rem, 5vw, 4rem);
            font-weight: 900;
            background: linear-gradient(45deg, #8b5cf6, #06b6d4);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }
        
        .subtitle {
            font-size: 1.2rem;
            color: #94a3b8;
            margin-bottom: 20px;
        }
        
        .status-bar {
            display: flex;
            justify-content: center;
            gap: 30px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        
        .status-item {
            background: var(--card-bg);
            padding: 15px 25px;
            border-radius: 15px;
            text-align: center;
            border: 1px solid #334155;
        }
        
        .status-label {
            font-size: 0.9rem;
            color: #94a3b8;
            margin-bottom: 5px;
        }
        
        .status-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--accent);
        }
        
        .main-display {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 40px;
            margin-bottom: 40px;
        }
        
        @media (max-width: 1024px) {
            .main-display {
                grid-template-columns: 1fr;
                gap: 30px;
            }
        }
        
        .current-number {
            background: var(--card-bg);
            border-radius: 20px;
            padding: 40px;
            text-align: center;
            border: 1px solid #334155;
            position: relative;
            overflow: hidden;
        }
        
        .current-number::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(139,92,246,0.1) 0%, transparent 70%);
            animation: pulse 2s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.3; }
            50% { transform: scale(1.1); opacity: 0.1; }
        }
        
        .number-display {
            position: relative;
            z-index: 1;
            font-size: clamp(4rem, 10vw, 8rem);
            font-weight: 900;
            color: #8b5cf6;
            margin-bottom: 10px;
            text-shadow: 0 0 20px rgba(139,92,246,0.5);
        }
        
        .number-letter {
            font-size: clamp(1.5rem, 3vw, 2.5rem);
            color: #06b6d4;
            font-weight: 600;
        }
        
        .waiting-message {
            color: #94a3b8;
            font-size: 1.5rem;
        }
        
        .numbers-grid {
            background: var(--card-bg);
            border-radius: 20px;
            padding: 30px;
            border: 1px solid #334155;
        }
        
        .grid-header {
            display: flex;
            justify-content: center;
            margin-bottom: 25px;
        }
        
        .bingo-letters {
            display: flex;
            gap: 20px;
        }
        
        .letter-column {
            text-align: center;
            min-width: 60px;
        }
        
        .letter-header {
            font-size: 2rem;
            font-weight: 900;
            color: #8b5cf6;
            margin-bottom: 15px;
        }
        
        .numbers-column {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .number-ball {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            border: 2px solid #334155;
        }
        
        .number-ball.drawn {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border-color: #10b981;
            transform: scale(1.1);
            box-shadow: 0 4px 15px rgba(16,185,129,0.4);
        }
        
        .number-ball.not-drawn {
            background: #1e293b;
            color: #64748b;
            border-color: #475569;
        }
        
        .number-ball.latest {
            animation: highlight 1s ease-in-out;
            box-shadow: 0 0 25px rgba(139,92,246,0.8);
        }
        
        @keyframes highlight {
            0% { transform: scale(1); }
            50% { transform: scale(1.3); }
            100% { transform: scale(1.1); }
        }
        
        .game-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }
        
        .info-card {
            background: var(--card-bg);
            padding: 20px;
            border-radius: 15px;
            text-align: center;
            border: 1px solid #334155;
        }
        
        .info-title {
            color: #94a3b8;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        
        .info-value {
            font-size: 2rem;
            font-weight: 700;
            color: #06b6d4;
        }
        
        .footer {
            text-align: center;
            margin-top: 40px;
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .state-indicator {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .state-setup { background: #fef3c7; color: #92400e; }
        .state-playing { background: #dcfce7; color: #166534; }
        .state-paused { background: #fee2e2; color: #991b1b; }
        
        /* Responsividade */
        @media (max-width: 768px) {
            .status-bar {
                gap: 15px;
            }
            
            .status-item {
                padding: 12px 20px;
            }
            
            .bingo-letters {
                gap: 10px;
            }
            
            .letter-column {
                min-width: 45px;
            }
            
            .number-ball {
                width: 40px;
                height: 40px;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 class="title">🎱 BINGO</h1>
            <p class="subtitle">Ecrã Público - Acompanha os números sorteados</p>
            
            <div class="status-bar">
                <div class="status-item">
                    <div class="status-label">Rodada</div>
                    <div class="status-value"><span id="currentRound">1</span>/3</div>
                </div>
                <div class="status-item">
                    <div class="status-label">Estado</div>
                    <div class="status-value">
                        <span class="state-indicator state-setup" id="gameStatus">Aguardando</span>
                    </div>
                </div>
                <div class="status-item">
                    <div class="status-label">Jogadores</div>
                    <div class="status-value" id="totalPlayers">0</div>
                </div>
            </div>
        </div>

        <div class="main-display">
            <div class="current-number">
                <div id="currentNumberDisplay">
                    <div class="waiting-message">Aguardando próximo número...</div>
                </div>
            </div>

            <div class="numbers-grid">
                <div class="grid-header">
                    <div class="bingo-letters">
                        <div class="letter-column">
                            <div class="letter-header">B</div>
                            <div class="numbers-column" id="col-B"></div>
                        </div>
                        <div class="letter-column">
                            <div class="letter-header">I</div>
                            <div class="numbers-column" id="col-I"></div>
                        </div>
                        <div class="letter-column">
                            <div class="letter-header">N</div>
                            <div class="numbers-column" id="col-N"></div>
                        </div>
                        <div class="letter-column">
                            <div class="letter-header">G</div>
                            <div class="numbers-column" id="col-G"></div>
                        </div>
                        <div class="letter-column">
                            <div class="letter-header">O</div>
                            <div class="numbers-column" id="col-O"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="game-info">
            <div class="info-card">
                <div class="info-title">Números Sorteados</div>
                <div class="info-value" id="drawnCount">0</div>
            </div>
            <div class="info-card">
                <div class="info-title">Números Restantes</div>
                <div class="info-value" id="remainingCount">75</div>
            </div>
            <div class="info-card">
                <div class="info-title">Último Número</div>
                <div class="info-value" id="lastNumberInfo">—</div>
            </div>
        </div>

        <div class="footer">
            <p>💡 Este ecrã atualiza automaticamente. Mantém esta página aberta para acompanhar o jogo.</p>
            <p style="margin-top:10px;">
                <a href="player.php" style="color:#8b5cf6;">👤 Sou um jogador</a> | 
                <a href="admin.php" style="color:#8b5cf6;">⚙️ Administração</a>
            </p>
        </div>
    </div>

    <script>
        let gameState = {
            drawnNumbers: [],
            gameState: 'setup',
            currentRound: 1,
            totalPlayers: 0
        };

        // Elementos DOM
        const currentNumberDisplay = document.getElementById('currentNumberDisplay');
        const gameStatus = document.getElementById('gameStatus');
        const currentRound = document.getElementById('currentRound');
        const totalPlayers = document.getElementById('totalPlayers');
        const drawnCount = document.getElementById('drawnCount');
        const remainingCount = document.getElementById('remainingCount');
        const lastNumberInfo = document.getElementById('lastNumberInfo');

        // Função para obter letra BINGO
        function getBingoLetter(number) {
            if (number >= 1 && number <= 15) return 'B';
            if (number >= 16 && number <= 30) return 'I';
            if (number >= 31 && number <= 45) return 'N';
            if (number >= 46 && number <= 60) return 'G';
            if (number >= 61 && number <= 75) return 'O';
            return '';
        }

        // Buscar estado público do jogo
        async function fetchPublicState() {
            try {
                const response = await fetch('?action=get_public_state');
                const data = await response.json();
                
                if (data.ok) {
                    updateGameState(data.state);
                }
            } catch (error) {
                console.error('Erro ao buscar estado:', error);
            }
        }

        // Atualizar estado do jogo
        function updateGameState(newState) {
            const prevDrawnCount = gameState.drawnNumbers.length;
            gameState = newState;
            
            renderGameStatus();
            renderCurrentNumber();
            renderNumbersGrid(prevDrawnCount);
            renderGameInfo();
        }

        // Renderizar status do jogo
        function renderGameStatus() {
            gameStatus.textContent = gameState.gameState === 'setup' ? 'Aguardando' :
                                   gameState.gameState === 'playing' ? 'Em Jogo' :
                                   gameState.gameState === 'paused' ? 'Pausado' : 'Finalizado';
            
            gameStatus.className = `state-indicator state-${gameState.gameState}`;
            currentRound.textContent = gameState.currentRound;
            totalPlayers.textContent = gameState.totalPlayers;
        }

        // Renderizar número atual
        function renderCurrentNumber() {
            if (gameState.drawnNumbers && gameState.drawnNumbers.length > 0) {
                const lastNumber = gameState.drawnNumbers[gameState.drawnNumbers.length - 1];
                const letter = getBingoLetter(lastNumber);
                
                currentNumberDisplay.innerHTML = `
                    <div class="number-letter">${letter}</div>
                    <div class="number-display">${lastNumber}</div>
                `;
            } else {
                currentNumberDisplay.innerHTML = '<div class="waiting-message">Aguardando próximo número...</div>';
            }
        }

        // Renderizar grade de números
        function renderNumbersGrid(prevDrawnCount) {
            const columns = {
                'B': { range: [1, 15], element: document.getElementById('col-B') },
                'I': { range: [16, 30], element: document.getElementById('col-I') },
                'N': { range: [31, 45], element: document.getElementById('col-N') },
                'G': { range: [46, 60], element: document.getElementById('col-G') },
                'O': { range: [61, 75], element: document.getElementById('col-O') }
            };

            const drawnSet = new Set(gameState.drawnNumbers || []);
            const latestNumber = gameState.drawnNumbers && gameState.drawnNumbers.length > prevDrawnCount ? 
                               gameState.drawnNumbers[gameState.drawnNumbers.length - 1] : null;

            Object.keys(columns).forEach(letter => {
                const col = columns[letter];
                col.element.innerHTML = '';
                
                for (let i = col.range[0]; i <= col.range[1]; i++) {
                    const ball = document.createElement('div');
                    ball.className = 'number-ball';
                    ball.textContent = i;
                    
                    if (drawnSet.has(i)) {
                        ball.classList.add('drawn');
                        if (i === latestNumber) {
                            ball.classList.add('latest');
                        }
                    } else {
                        ball.classList.add('not-drawn');
                    }
                    
                    col.element.appendChild(ball);
                }
            });
        }

        // Renderizar informações do jogo
        function renderGameInfo() {
            const drawn = gameState.drawnNumbers ? gameState.drawnNumbers.length : 0;
            drawnCount.textContent = drawn;
            remainingCount.textContent = 75 - drawn;
            
            if (drawn > 0) {
                const lastNumber = gameState.drawnNumbers[gameState.drawnNumbers.length - 1];
                const letter = getBingoLetter(lastNumber);
                lastNumberInfo.textContent = `${letter}-${lastNumber}`;
            } else {
                lastNumberInfo.textContent = '—';
            }
        }

        // Inicializar grade vazia
        function initializeGrid() {
            renderNumbersGrid(0);
        }

        // Atualização automática
        function startAutoUpdate() {
            // Atualizar a cada 2 segundos
            setInterval(fetchPublicState, 2000);
        }

        // Inicializar aplicação
        function init() {
            initializeGrid();
            fetchPublicState();
            startAutoUpdate();
        }

        // Iniciar quando a página carregar
        document.addEventListener('DOMContentLoaded', init);
    </script>
</body>
</html>