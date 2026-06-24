<?php
session_start();
$allowedLangs = ['pt', 'en'];
 

// Idioma padrão
if (!isset($_SESSION['lang']) || !in_array($_SESSION['lang'], $allowedLangs, true)) {
    $_SESSION['lang'] = 'pt';
}
if (isset($_GET['lang']) && in_array((string)$_GET['lang'], $allowedLangs, true)) {
    $_SESSION['lang'] = (string)$_GET['lang'];
    header("Location: support.php");
    exit;
}
$lang = include __DIR__ . "/lang/{$_SESSION['lang']}.php";

$rootConfig = require 'config.php';
$siteName = $rootConfig['site']['name'] ?? 'Lineage II Server';
$whatsapp = $rootConfig['site']['whatsapp_link'] ?? '';
$discord = $rootConfig['site']['discord'] ?? '';
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?>">
<head>
    <meta charset="UTF-8" />
    <title><?= htmlspecialchars($siteName); ?> Support</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="shortcut icon" href="public/ucp/icon/favicon.png">
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <style>
body, html {
  height: 100%;
  font-family: 'Orbitron', sans-serif;
  background: linear-gradient(to bottom, #111111 0%, #1b110e 100%);
  overflow: hidden;
  color: #eee;
}

/* Fundo com leve partícula/fumaça */
body::before, body::after {
  content: "";
  position: fixed;
  top: -50%;
  left: -50%;
  width: 200%;
  height: 200%;
  background: radial-gradient(circle at 40% 40%, rgba(255, 210, 170, 0.02), transparent 60%),
              radial-gradient(circle at 60% 60%, rgba(255, 255, 255, 0.04), transparent 50%);
  animation: smokeMove 45s linear infinite;
  z-index: 0;
}
body::after {
  animation-delay: 20s;
  filter: blur(60px);
}
        .support-container {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            padding: 20px;
            box-sizing: border-box;
            position: relative;
            z-index: 5;
        }

        .support-card {
            background: rgba(24, 20, 20, 0.92);
            border: 1px solid rgba(255, 191, 115, 0.15);
            border-radius: 18px;
            padding: 45px 35px;
            max-width: 500px;
            width: 100%;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5), 0 0 25px rgba(255, 191, 115, 0.05);
            animation: fadeIn 0.8s ease-out;
        }

        .support-icon {
            font-size: 60px;
            color: #eec889;
            margin-bottom: 20px;
            text-shadow: 0 0 15px rgba(238, 200, 137, 0.4);
            animation: pulse 2.5s infinite ease-in-out;
        }

        .support-card h2 {
            font-family: 'Cinzel Decorative', serif;
            font-size: 22px;
            color: #eec889;
            margin-bottom: 12px;
            letter-spacing: 1px;
        }

        .support-card p {
            font-size: 13.5px;
            color: #ccc;
            line-height: 1.6;
            margin-bottom: 30px;
        }

        .support-buttons {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-bottom: 25px;
        }

        .btn-support {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 15px 20px;
            border-radius: 10px;
            font-weight: bold;
            font-size: 15px;
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .btn-whatsapp {
            background: linear-gradient(135deg, #25D366, #128C7E);
            color: #fff;
            border: 1px solid rgba(37, 211, 102, 0.2);
        }

        .btn-whatsapp:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(37, 211, 102, 0.4);
            color: #fff;
        }

        .btn-discord {
            background: linear-gradient(135deg, #5865F2, #4752C4);
            color: #fff;
            border: 1px solid rgba(88, 101, 242, 0.2);
        }

        .btn-discord:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(88, 101, 242, 0.4);
            color: #fff;
        }

        .support-hint {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 11.5px;
            color: #888;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: 18px;
        }

        .support-hint i {
            color: #eec889;
        }

        .lang-icons {
            margin-top: 20px;
            display: flex;
            justify-content: center;
            gap: 15px;
        }

        .lang-icons img {
            width: 24px;
            height: 16px;
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s;
        }

        .lang-icons img:hover {
            opacity: 1;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.04);
            }
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>

<div class="support-container">
    <div class="support-card">
        <div class="support-icon">
            <i class="fa-solid fa-headset"></i>
        </div>
        <h2><?= $lang['support_title'] ?></h2>
        <p><?= $lang['support_desc'] ?></p>
        
        <div class="support-buttons">
            <?php if ($whatsapp): ?>
                <a href="<?= htmlspecialchars($whatsapp) ?>" target="_blank" class="btn-support btn-whatsapp">
                    <i class="fa-brands fa-whatsapp"></i>
                    <span><?= $lang['support_button_whatsapp'] ?></span>
                </a>
            <?php endif; ?>
            
            <?php if ($discord): ?>
                <a href="<?= htmlspecialchars($discord) ?>" target="_blank" class="btn-support btn-discord">
                    <i class="fa-brands fa-discord"></i>
                    <span><?= $lang['support_button_discord'] ?></span>
                </a>
            <?php endif; ?>
        </div>
        
        <div class="support-hint">
            <i class="fa-solid fa-circle-info"></i>
            <span><?= $lang['support_online_hint'] ?></span>
        </div>

        <div class="lang-icons">
            <a href="?lang=pt"><img src="assets/img/pt.png" alt="Português" /></a>
            <a href="?lang=en"><img src="assets/img/us.png" alt="English" /></a>
        </div>
    </div>
</div>

</body>
</html>
