<?php
// database.php - Sistema de Base de Dados MySQL para o Bingo (CORRIGIDO)
class BingoDatabase {
    private $pdo; 

    public function __construct(
        $host = 'localhost',
        $dbname = 'bingo',
        $user = 'root',
        $pass = ''
    ) {
        try {
            $this->pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->createTables();
        } catch (PDOException $e) {
            die("Erro na base de dados: " . $e->getMessage());
        }
    }

    private function createTables() {
        $sql = "
CREATE TABLE IF NOT EXISTS games (
    id INT PRIMARY KEY AUTO_INCREMENT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    current_round INT DEFAULT 1,
    max_rounds INT DEFAULT 3,
    game_state VARCHAR(20) DEFAULT 'setup',
    draw_order TEXT,
    drawn_numbers TEXT
);

CREATE TABLE IF NOT EXISTS cards (
    id VARCHAR(64) PRIMARY KEY,
    game_id INT,
    grid_data TEXT,
    player_name VARCHAR(100),
    assigned TINYINT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (game_id) REFERENCES games(id)
);

CREATE TABLE IF NOT EXISTS players (
    id INT PRIMARY KEY AUTO_INCREMENT,
    game_id INT,
    name VARCHAR(100),
    total_points INT DEFAULT 0,
    round1_points INT DEFAULT 0,
    round2_points INT DEFAULT 0,
    round3_points INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (game_id) REFERENCES games(id),
    UNIQUE(game_id, name)
);

CREATE TABLE IF NOT EXISTS player_marks (
    id INT PRIMARY KEY AUTO_INCREMENT,
    card_id VARCHAR(64),
    game_id INT,
    round INT,
    marked_numbers TEXT,
    points INT DEFAULT 0,
    last_updated DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (card_id) REFERENCES cards(id),
    FOREIGN KEY (game_id) REFERENCES games(id),
    UNIQUE(card_id, game_id, round)
);

CREATE TABLE IF NOT EXISTS game_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    game_id INT,
    action VARCHAR(50),
    details TEXT,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (game_id) REFERENCES games(id)
);
        ";
        $this->pdo->exec($sql);
    }

    // Criar novo jogo
    public function createGame($maxRounds = 3) {
        $drawOrder = json_encode($this->shuffleRange(1, 75));

        $stmt = $this->pdo->prepare("
            INSERT INTO games (max_rounds, draw_order, drawn_numbers) 
            VALUES (?, ?, '[]')
        ");
        $stmt->execute([$maxRounds, $drawOrder]);

        return $this->pdo->lastInsertId();
    }

    // Obter jogo atual (ou criar se não existir)
    public function getCurrentGame() {
        $stmt = $this->pdo->query("SELECT * FROM games ORDER BY id DESC LIMIT 1");
        $game = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$game) {
            $gameId = $this->createGame();
            return $this->getCurrentGame();
        }

        return $game;
    }

    // Atualizar estado do jogo
    public function updateGameState($gameId, $state, $round = null, $drawnNumbers = null) {
        $sql = "UPDATE games SET game_state = ?";
        $params = [$state];

        if ($round !== null) {
            $sql .= ", current_round = ?";
            $params[] = $round;
        }

        if ($drawnNumbers !== null) {
            $sql .= ", drawn_numbers = ?";
            $params[] = json_encode($drawnNumbers);
        }

        $sql .= " WHERE id = ?";
        $params[] = $gameId;

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    // Sortear próximo número
    public function drawNextNumber($gameId) {
        $game = $this->getGameById($gameId);
        if (!$game) return false;

        $drawOrder = json_decode($game['draw_order'], true);
        $drawnNumbers = json_decode($game['drawn_numbers'], true);

        if (count($drawnNumbers) >= count($drawOrder)) {
            return false; // Todos os números foram sorteados
        }

        $nextNumber = $drawOrder[count($drawnNumbers)];
        $drawnNumbers[] = $nextNumber;

        $this->updateGameState($gameId, $game['game_state'], null, $drawnNumbers);
        $this->logAction($gameId, 'number_drawn', ['number' => $nextNumber]);

        return $nextNumber;
    }

    // Guardar cartela - CORRIGIDO para MySQL
    public function saveCard($gameId, $cardId, $gridData, $playerName = '') {
        $stmt = $this->pdo->prepare("
            INSERT INTO cards (id, game_id, grid_data, player_name, assigned) 
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            grid_data = VALUES(grid_data), 
            player_name = VALUES(player_name), 
            assigned = VALUES(assigned)
        ");

        $assigned = !empty($playerName) ? 1 : 0;
        return $stmt->execute([$cardId, $gameId, json_encode($gridData), $playerName, $assigned]);
    }

    // Atribuir cartela a jogador - CORRIGIDO para MySQL
    public function assignCard($gameId, $cardId, $playerName) {
        // Atualizar cartela
        $stmt = $this->pdo->prepare("
            UPDATE cards SET player_name = ?, assigned = 1 WHERE id = ? AND game_id = ?
        ");
        $stmt->execute([$playerName, $cardId, $gameId]);

        // Criar/atualizar jogador - CORRIGIDO para MySQL
        $stmt = $this->pdo->prepare("
            INSERT INTO players (game_id, name) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE name = VALUES(name)
        ");
        $stmt->execute([$gameId, $playerName]);

        $this->logAction($gameId, 'card_assigned', [
            'card_id' => $cardId, 
            'player_name' => $playerName
        ]);

        return true;
    }

    // Obter cartelas do jogo
    public function getGameCards($gameId) {
        $stmt = $this->pdo->prepare("SELECT * FROM cards WHERE game_id = ? ORDER BY created_at");
        $stmt->execute([$gameId]);

        $cards = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cards[] = [
                'id' => $row['id'],
                'grid' => json_decode($row['grid_data'], true),
                'playerName' => $row['player_name'] ?? '',
                'assigned' => (bool)$row['assigned']
            ];
        }

        return $cards;
    }

    // Obter cartela específica
    public function getCard($cardId) {
        $stmt = $this->pdo->prepare("SELECT * FROM cards WHERE id = ?");
        $stmt->execute([$cardId]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($card) {
            return [
                'id' => $card['id'],
                'grid' => json_decode($card['grid_data'], true),
                'playerName' => $card['player_name'] ?? '',
                'assigned' => (bool)$card['assigned'],
                'gameId' => $card['game_id']
            ];
        }

        return null;
    }

    // Guardar marcações do jogador - CORRIGIDO para MySQL
    public function savePlayerMarks($cardId, $gameId, $round, $markedNumbers, $points) {
        $stmt = $this->pdo->prepare("
            INSERT INTO player_marks (card_id, game_id, round, marked_numbers, points, last_updated)
            VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE 
            marked_numbers = VALUES(marked_numbers),
            points = VALUES(points),
            last_updated = CURRENT_TIMESTAMP
        ");

        return $stmt->execute([$cardId, $gameId, $round, json_encode($markedNumbers), $points]);
    }

    // Obter marcações do jogador
    public function getPlayerMarks($cardId, $gameId, $round) {
        $stmt = $this->pdo->prepare("
            SELECT marked_numbers, points FROM player_marks 
            WHERE card_id = ? AND game_id = ? AND round = ?
        ");
        $stmt->execute([$cardId, $gameId, $round]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            return [
                'marked_numbers' => json_decode($result['marked_numbers'], true) ?? [],
                'points' => (int)$result['points']
            ];
        }

        return ['marked_numbers' => [], 'points' => 0];
    }

    // Atualizar pontos do jogador
    public function updatePlayerPoints($gameId, $playerName, $round, $points) {
        $roundColumn = "round{$round}_points";

        // Atualizar pontos da rodada específica
        $stmt = $this->pdo->prepare("
            UPDATE players SET $roundColumn = ? WHERE game_id = ? AND name = ?
        ");
        $stmt->execute([$points, $gameId, $playerName]);

        // Calcular e atualizar total
        $stmt = $this->pdo->prepare("
            UPDATE players SET total_points = round1_points + round2_points + round3_points 
            WHERE game_id = ? AND name = ?
        ");
        $stmt->execute([$gameId, $playerName]);
    }

    // Obter jogadores do jogo
    public function getGamePlayers($gameId) {
        $stmt = $this->pdo->prepare("SELECT * FROM players WHERE game_id = ? ORDER BY total_points DESC");
        $stmt->execute([$gameId]);

        $players = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $players[$row['name']] = [
                'name' => $row['name'],
                'totalPoints' => (int)$row['total_points'],
                'roundPoints' => [
                    (int)$row['round1_points'],
                    (int)$row['round2_points'],
                    (int)$row['round3_points']
                ]
            ];
        }

        return $players;
    }

    // Obter jogo por ID
    public function getGameById($gameId) {
        $stmt = $this->pdo->prepare("SELECT * FROM games WHERE id = ?");
        $stmt->execute([$gameId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Reset da rodada
    public function resetRound($gameId) {
        $drawOrder = json_encode($this->shuffleRange(1, 75));

        $stmt = $this->pdo->prepare("
            UPDATE games SET drawn_numbers = '[]', draw_order = ?, game_state = 'setup' 
            WHERE id = ?
        ");

        return $stmt->execute([$drawOrder, $gameId]);
    }

    // Próxima rodada
    public function nextRound($gameId) {
        $game = $this->getGameById($gameId);
        if (!$game || $game['current_round'] >= $game['max_rounds']) {
            return false;
        }

        $newRound = $game['current_round'] + 1;
        $drawOrder = json_encode($this->shuffleRange(1, 75));

        $stmt = $this->pdo->prepare("
            UPDATE games SET current_round = ?, drawn_numbers = '[]', draw_order = ?, game_state = 'setup' 
            WHERE id = ?
        ");

        $this->logAction($gameId, 'round_started', ['round' => $newRound]);

        return $stmt->execute([$newRound, $drawOrder, $gameId]);
    }

    // Log de ações
    public function logAction($gameId, $action, $details = []) {
        $stmt = $this->pdo->prepare("
            INSERT INTO game_history (game_id, action, details) 
            VALUES (?, ?, ?)
        ");

        return $stmt->execute([$gameId, $action, json_encode($details)]);
    }

    // Obter rankings
    public function getRankings($gameId) {
        $stmt = $this->pdo->prepare("
            SELECT name, total_points, round1_points, round2_points, round3_points 
            FROM players 
            WHERE game_id = ? 
            ORDER BY total_points DESC, name ASC
        ");
        $stmt->execute([$gameId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Obter estado completo do jogo
    public function getGameState($gameId) {
        $game = $this->getGameById($gameId);
        if (!$game) return null;

        return [
            'gameId' => $game['id'],
            'currentRound' => (int)$game['current_round'],
            'maxRounds' => (int)$game['max_rounds'],
            'gameState' => $game['game_state'],
            'drawOrder' => json_decode($game['draw_order'], true) ?? [],
            'drawnNumbers' => json_decode($game['drawn_numbers'], true) ?? [],
            'cards' => $this->getGameCards($gameId),
            'players' => $this->getGamePlayers($gameId)
        ];
    }

    // Utility: shuffle range
    private function shuffleRange($min, $max) {
        $arr = range($min, $max);
        shuffle($arr);
        return $arr;
    }

    // Limpar jogos antigos (manter apenas os últimos N) - CORRIGIDO para MySQL
    public function cleanupOldGames($keepLast = 10) {
        $stmt = $this->pdo->prepare("
            DELETE FROM games WHERE id NOT IN (
                SELECT * FROM (
                    SELECT id FROM games ORDER BY id DESC LIMIT ?
                ) AS temp
            )
        ");

        return $stmt->execute([$keepLast]);
    }

    // Obter estatísticas
    public function getStats($gameId) {
        $stats = [];

        // Total de jogos
        $stmt = $this->pdo->query("SELECT COUNT(*) as total FROM games");
        $stats['total_games'] = $stmt->fetchColumn();

        // Jogadores únicos
        $stmt = $this->pdo->query("SELECT COUNT(DISTINCT name) as total FROM players");
        $stats['unique_players'] = $stmt->fetchColumn();

        // Cartelas criadas
        $stmt = $this->pdo->query("SELECT COUNT(*) as total FROM cards");
        $stats['total_cards'] = $stmt->fetchColumn();

        // Top jogadores (todos os jogos)
        $stmt = $this->pdo->query("
            SELECT name, SUM(total_points) as points, COUNT(*) as games 
            FROM players 
            GROUP BY name 
            ORDER BY points DESC 
            LIMIT 10
        ");
        $stats['top_players'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $stats;
    }
}

// Função helper para obter instância da base de dados
function getBingoDb() {
    static $db = null;
    if ($db === null) {
        $db = new BingoDatabase();
    }
    return $db;
}
?>