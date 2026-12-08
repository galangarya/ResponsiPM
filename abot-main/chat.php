<?php
date_default_timezone_set("Asia/Jakarta");
session_start();
require_once "funcs.php";

// Inisialisasi riwayat chat di session PHP
if (!isset($_SESSION["chat_history"])) {
    $_SESSION["chat_history"] = [
        [
            "sender" => "bot",
            "text" => "Halo! Aku ABot 👋\nAda yang bisa aku bantu hari ini? Silakan ketik pertanyaanmu di bawah.",
            "time" => date("H:i")
        ]
    ];
    $_SESSION["last_context"] = "";
}

// Jika tombol Reset ditekan
if (isset($_POST["reset"])) {
    unset($_SESSION["chat_history"]);
    unset($_SESSION["last_context"]);
    header("Location: chat.php");
    exit;
}

// Jika form pesan dikirim
if ($_SERVER["REQUEST_METHOD"] === "POST" && !empty(trim($_POST["message"] ?? ""))) {
    $userInput = trim($_POST["message"]);
    $now = date("H:i");

    // Simpan pesan user ke riwayat
    $_SESSION["chat_history"][] = [
        "sender" => "user",
        "text" => $userInput,
        "time" => $now
    ];

    // Ambil jawaban langsung dari data.json lewat funcs.php
    $knowledge = load_data("data.json");
    if ($knowledge === false || !is_array($knowledge)) {
        $botReply = "Gagal memuat basis pengetahuan (data.json).";
    } else {
        $context = $_SESSION["last_context"] ?? "";
        $botReply = get_response($userInput, $knowledge, $context);

        // Simpan konteks jika pertanyaan lebih dari 2 kata
        if (count(preg_split("/\s+/", $userInput)) > 2) {
            $_SESSION["last_context"] = $userInput;
        }
    }

    // Simpan balasan bot ke riwayat
    $_SESSION["chat_history"][] = [
        "sender" => "bot",
        "text" => $botReply,
        "time" => date("H:i")
    ];

    // Redirect agar tidak mengirim ulang form saat halaman di-refresh
    header("Location: chat.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>ABot Chat Client (PHP)</title>
  <style>
    :root {
      --primary: #5c8359;
      --primary-dark: #466943;
      --primary-light: #e6f0e5;
      --user-bubble: #5c8359;
      --bot-bubble: #f4f6f4;
      --text-dark: #1e291e;
      --text-muted: #6c7a6b;
      --border-color: #dce5db;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }

    body {
      background: linear-gradient(135deg, #dce7db 0%, #eef3ed 100%);
      display: flex;
      justify-content: center;
      align-items: center;
      min-height: 100vh;
      padding: 16px;
    }

    .chat-container {
      width: 100%;
      max-width: 520px;
      height: 88vh;
      max-height: 840px;
      background-color: #ffffff;
      border-radius: 20px;
      display: flex;
      flex-direction: column;
      overflow: hidden;
      box-shadow: 0 16px 40px rgba(34, 54, 33, 0.12);
    }

    .chat-header {
      background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
      color: #ffffff;
      padding: 16px 20px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .header-left {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .bot-avatar-header {
      width: 40px;
      height: 40px;
      border-radius: 12px;
      background-color: rgba(255, 255, 255, 0.2);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
    }

    .header-info h1 {
      font-size: 16px;
      font-weight: 600;
    }

    .status-badge {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      color: #dcecdc;
      margin-top: 2px;
    }

    .status-dot {
      width: 8px;
      height: 8px;
      background-color: #7ef285;
      border-radius: 50%;
    }

    .clear-btn {
      background: rgba(255, 255, 255, 0.16);
      border: none;
      color: #ffffff;
      padding: 7px 12px;
      border-radius: 8px;
      font-size: 12px;
      cursor: pointer;
    }

    .clear-btn:hover {
      background: rgba(255, 255, 255, 0.28);
    }

    .chat-messages {
      flex: 1;
      padding: 20px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 16px;
      background-color: #fbfdfb;
    }

    .msg-row {
      display: flex;
      align-items: flex-end;
      gap: 8px;
    }

    .msg-row.user {
      justify-content: flex-end;
    }

    .msg-row.bot {
      justify-content: flex-start;
    }

    .msg-avatar {
      width: 30px;
      height: 30px;
      border-radius: 50%;
      background-color: var(--primary-light);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 14px;
      flex-shrink: 0;
    }

    .msg-content {
      max-width: 76%;
      display: flex;
      flex-direction: column;
    }

    .msg-row.user .msg-content {
      align-items: flex-end;
    }

    .bubble {
      padding: 11px 15px;
      border-radius: 16px;
      font-size: 14px;
      line-height: 1.5;
      word-wrap: break-word;
      white-space: pre-line;
    }

    .msg-row.user .bubble {
      background-color: var(--user-bubble);
      color: #ffffff;
      border-bottom-right-radius: 4px;
    }

    .msg-row.bot .bubble {
      background-color: var(--bot-bubble);
      color: var(--text-dark);
      border-bottom-left-radius: 4px;
      border: 1px solid var(--border-color);
    }

    .timestamp {
      font-size: 10.5px;
      color: var(--text-muted);
      margin-top: 4px;
      padding: 0 4px;
    }

    /* Quick Replies berbasis tombol submit PHP */
    .quick-replies {
      display: flex;
      gap: 8px;
      padding: 10px 16px 6px;
      overflow-x: auto;
      background-color: #ffffff;
      border-top: 1px solid #f0f4ef;
    }

    .quick-replies button {
      background-color: var(--primary-light);
      color: var(--primary-dark);
      border: 1px solid #cde0cc;
      border-radius: 20px;
      padding: 6px 13px;
      font-size: 12px;
      font-weight: 500;
      white-space: nowrap;
      cursor: pointer;
    }

    .quick-replies button:hover {
      background-color: var(--primary);
      color: #ffffff;
    }

    .chat-input-area {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 12px 16px 16px;
      background-color: #ffffff;
    }

    .chat-input-area input {
      flex: 1;
      padding: 12px 16px;
      border: 1.5px solid var(--border-color);
      border-radius: 24px;
      font-size: 14px;
      outline: none;
    }

    .chat-input-area input:focus {
      border-color: var(--primary);
    }

    .chat-input-area button {
      width: 44px;
      height: 44px;
      background-color: var(--primary);
      color: #ffffff;
      border: none;
      border-radius: 50%;
      font-size: 18px;
      font-weight: bold;
      cursor: pointer;
    }

    .chat-input-area button:hover {
      background-color: var(--primary-dark);
    }
  </style>
</head>
<body>
  <div class="chat-container">
    <div class="chat-header">
      <div class="header-left">
        <div class="bot-avatar-header">🤖</div>
        <div class="header-info">
          <h1>ABot Assistant</h1>
          <div class="status-badge">
            <span class="status-dot"></span>
            <span>Online • PHP Server</span>
          </div>
        </div>
      </div>
      <form method="POST">
        <button type="submit" name="reset" value="1" class="clear-btn">Reset</button>
      </form>
    </div>

    <div class="chat-messages">
      <?php foreach ($_SESSION["chat_history"] as $msg): ?>
        <div class="msg-row <?= htmlspecialchars($msg["sender"]) ?>">
          <?php if ($msg["sender"] === "bot"): ?>
            <div class="msg-avatar">🤖</div>
          <?php endif; ?>
          <div class="msg-content">
            <div class="bubble"><?= htmlspecialchars($msg["text"]) ?></div>
            <span class="timestamp"><?= htmlspecialchars($msg["time"]) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Tombol Saran Cepat (murni form POST PHP) -->
    <form method="POST" class="quick-replies">
      <button type="submit" name="message" value="Kamu siapa?">👋 Kamu siapa?</button>
      <button type="submit" name="message" value="Apa itu vibe coding?">💻 Apa itu vibe coding?</button>
      <button type="submit" name="message" value="Tutorial ngoding dong">🚀 Tutorial ngoding</button>
      <button type="submit" name="message" value="Rekomendasi tool untuk vibe coding">🛠️ Tools AI</button>
    </form>

    <!-- Input Pesan Utama -->
    <form method="POST" class="chat-input-area">
      <input
        type="text"
        name="message"
        placeholder="Ketik pertanyaanmu di sini..."
        autocomplete="off"
        autofocus
        required
      />
      <button type="submit" title="Kirim pesan">&gt;</button>
    </form>
  </div>
</body>
</html>