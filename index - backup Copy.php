<?php
// =========================================
// FTP FILE HUNTER - ULTIMATE STABLE VERSION
// =========================================
// Set your master server URL here
$base_url = "https://ftp.ctgfun.com";

$request_dir = isset($_GET['dir']) ? (string)$_GET['dir'] : '';
$request_dir = str_replace(array('../', '..\\'), '', $request_dir);
$request_dir = trim($request_dir, '/');

function encode_url_path($path) {
    if (empty($path)) return '';
    $parts = explode('/', $path);
    $encoded_parts = array_map('rawurlencode', $parts);
    return implode('/', $encoded_parts);
}

// Build target URL to scrape
$target_url = rtrim($base_url, '/') . '/';
if ($request_dir !== '') {
    $target_url .= encode_url_path($request_dir) . '/';
}

// Fetch remote HTML directory listing
function fetch_html($url) {
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $html = curl_exec($ch);
        curl_close($ch);
        return $html;
    } else {
        return @file_get_contents($url);
    }
}

$html = fetch_html($target_url);

$folders = [];
$files = [];

if ($html) {
    preg_match_all('/<a\s+href=["\']([^"\']+)["\']/i', $html, $matches);
    
    if (!empty($matches[1])) {
        foreach ($matches[1] as $link) {
            // Ignore system links
            if (strpos($link, '?') === 0 || $link === '../' || $link === '/' || stripos($link, 'index.php') !== false) {
                continue;
            }
            
            $decoded_name = rawurldecode($link);
            $is_folder = (substr($decoded_name, -1) === '/');
            $clean_name = rtrim($decoded_name, '/');
            
            $rel_path = $request_dir !== '' ? $request_dir . '/' . $clean_name : $clean_name;
            
            if ($is_folder) {
                $folders[] = ['name' => $clean_name, 'path' => $rel_path];
            } else {
                $files[] = ['name' => $clean_name, 'path' => $rel_path];
            }
        }
    }
}

$breadcrumbs = explode('/', $request_dir);
$bc_path = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>FTP File Hunter Pro</title>
    <style>
        :root {
            --bg-color: #0f172a;
            --glass-bg: rgba(30, 41, 59, 0.6);
            --glass-border: rgba(255, 255, 255, 0.1);
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --accent: #38bdf8;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', system-ui, sans-serif; -webkit-tap-highlight-color: transparent; }
        
        body { background-color: var(--bg-color); color: var(--text-main); min-height: 100vh; overflow-x: hidden; }

        /* Dynamic Aurora Background */
        body::before, body::after {
            content: ''; position: fixed; width: 60vw; height: 60vw; border-radius: 50%;
            filter: blur(90px); z-index: -1; opacity: 0.3; animation: float 20s infinite ease-in-out alternate;
        }
        body::before { background: radial-gradient(circle, rgba(56,189,248,0.5) 0%, rgba(15,23,42,0) 70%); top: -20%; left: -10%; }
        body::after { background: radial-gradient(circle, rgba(168,85,247,0.4) 0%, rgba(15,23,42,0) 70%); bottom: -20%; right: -10%; animation-delay: -10s; }

        @keyframes float { 0% { transform: translate(0, 0); } 100% { transform: translate(5%, 10%); } }

        .container { max-width: 1400px; margin: 0 auto; padding: 1.5rem; }

        /* Header & Navigation */
        .app-header {
            display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1.5rem;
            background: var(--glass-bg); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--glass-border); border-radius: 16px; padding: 1.5rem;
        }
        
        .app-title { font-size: 1.5rem; font-weight: 700; color: var(--text-main); }
        
        .breadcrumb { display: flex; gap: 0.5rem; align-items: center; font-size: 1rem; flex-wrap: wrap; margin-bottom: 0.5rem; }
        .breadcrumb a { color: var(--accent); text-decoration: none; font-weight: 500; padding: 0.2rem 0.5rem; border-radius: 6px; transition: background 0.2s; }
        .breadcrumb a:hover { background: rgba(56, 189, 248, 0.1); }
        .breadcrumb span { color: var(--text-muted); }

        /* Action Bar (Search & Sort) */
        .action-bar { display: flex; gap: 1rem; align-items: center; width: 100%; flex-wrap: wrap; }
        
        .search-box {
            flex: 1; min-width: 200px; position: relative;
            display: flex; align-items: center;
        }
        .search-box input {
            width: 100%; padding: 0.8rem 1rem 0.8rem 2.5rem; border-radius: 10px;
            background: rgba(15, 23, 42, 0.6); border: 1px solid var(--glass-border);
            color: white; font-size: 1rem; outline: none; transition: border-color 0.2s;
        }
        .search-box input:focus { border-color: var(--accent); }
        .search-icon { position: absolute; left: 10px; font-size: 1.2rem; }

        .btn-sort {
            background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.2); 
            color: white; padding: 0.8rem 1.2rem; border-radius: 10px; font-size: 0.95rem; font-weight: 600;
            cursor: pointer; transition: background 0.2s; display: flex; align-items: center; gap: 0.5rem;
        }
        .btn-sort:hover { background: rgba(255, 255, 255, 0.2); }

        /* Grid */
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.2rem; }

        .card { 
            background: var(--glass-bg); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--glass-border); border-radius: 14px; padding: 1.2rem; 
            display: flex; align-items: center; gap: 1rem; cursor: pointer; 
            transition: transform 0.2s, background 0.2s; text-decoration: none; color: var(--text-main); 
        }
        .card:hover { transform: translateY(-4px); background: rgba(255, 255, 255, 0.08); }
        .card:active { transform: scale(0.98); } 
        
        .card .icon { font-size: 2.2rem; flex-shrink: 0; }
        .card.folder .icon { color: #fbbf24; }
        .card.file .icon { color: var(--accent); }
        .card-name { font-size: 0.95rem; font-weight: 500; word-break: break-word; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4; }

        #noResults { display: none; width: 100%; text-align: center; padding: 3rem; color: var(--text-muted); font-size: 1.2rem; grid-column: 1 / -1; }

        /* Video Modal */
        .modal { 
            display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
            background: rgba(0, 0, 0, 0.9); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
            z-index: 1000; align-items: center; justify-content: center; flex-direction: column; padding: 1.5rem; 
        }
        .modal.active { display: flex; animation: fadeIn 0.3s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

        .player-wrapper { width: 100%; max-width: 1000px; display: flex; flex-direction: column; gap: 1rem; }
        .player-header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; width: 100%; }
        .now-playing { color: white; font-size: 1.1rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; }
        
        .video-container { background: #000; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.5); width: 100%; }
        video { width: 100%; max-height: 75vh; display: block; outline: none; }

        .actions { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .btn { 
            display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem;
            background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.2); 
            color: white; padding: 0.6rem 1rem; border-radius: 8px; font-size: 0.9rem; font-weight: 500;
            cursor: pointer; text-decoration: none; transition: background 0.2s; 
        }
        .btn:hover { background: rgba(255, 255, 255, 0.2); }
        .btn-blue { background: #0284c7; border-color: #0369a1; }
        .btn-blue:hover { background: #0369a1; }
        .btn-red { background: #e11d48; border-color: #be123c; }
        .btn-red:hover { background: #be123c; }

        @media (max-width: 768px) {
            .grid { grid-template-columns: repeat(auto-fill, minmax(100%, 1fr)); gap: 1rem; }
            .container { padding: 1rem; }
            .app-header { padding: 1rem; margin-bottom: 1.5rem; }
            .action-bar { flex-direction: column; align-items: stretch; }
            .btn-sort { justify-content: center; }
            
            .modal { padding: 0.5rem; justify-content: flex-start; padding-top: 2rem; }
            .player-header { flex-direction: column; align-items: flex-start; }
            .now-playing { width: 100%; white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; font-size: 1rem; }
            .actions { width: 100%; display: grid; grid-template-columns: 1fr 1fr; }
            .btn-close { grid-column: span 2; }
            video { max-height: auto; aspect-ratio: 16/9; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="app-header">
        <div class="app-title">🚀 FTP File Hunter Pro</div>
        <div class="breadcrumb">
            <a href="?dir=">🏠 Home</a>
            <?php foreach ($breadcrumbs as $crumb): ?>
                <?php if (!empty($crumb)): ?>
                    <span>/</span>
                    <?php 
                    $bc_path .= ($bc_path === '' ? '' : '/') . $crumb;
                    $encoded_bc = encode_url_path($bc_path);
                    echo '<a href="?dir=' . $encoded_bc . '">' . htmlspecialchars(urldecode($crumb)) . '</a>';
                    ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        
        <!-- Live Search & Sort -->
        <div class="action-bar">
            <div class="search-box">
                <span class="search-icon">🔍</span>
                <input type="text" id="searchInput" placeholder="Search files & folders instantly...">
            </div>
            <button class="btn-sort" id="sortBtn">↕️ Sort A-Z</button>
        </div>
    </div>

    <div class="grid" id="mainGrid">
        <?php foreach ($folders as $folder): ?>
            <?php $encoded_folder = encode_url_path($folder['path']); ?>
            <a href="?dir=<?= $encoded_folder ?>" class="card folder" data-name="<?= strtolower(htmlspecialchars($folder['name'])) ?>">
                <div class="icon">📁</div>
                <div class="card-name"><?= htmlspecialchars($folder['name']) ?></div>
            </a>
        <?php endforeach; ?>

        <?php foreach ($files as $file): ?>
            <?php 
                $encoded_path = encode_url_path($file['path']);
                $full_file_url = rtrim($base_url, '/') . '/' . $encoded_path;
            ?>
            <div class="card file" data-name="<?= strtolower(htmlspecialchars($file['name'])) ?>" onclick="openPlayer('<?= htmlspecialchars($full_file_url, ENT_QUOTES) ?>', '<?= htmlspecialchars($file['name'], ENT_QUOTES) ?>')">
                <div class="icon">🎬</div>
                <div class="card-name"><?= htmlspecialchars($file['name']) ?></div>
            </div>
        <?php endforeach; ?>
        
        <div id="noResults">🚫 No files or folders match your search.</div>
        
        <?php if (empty($folders) && empty($files)): ?>
            <div style="color: var(--text-muted); text-align: center; width: 100%; padding: 3rem 0; font-size: 1.2rem; grid-column: 1 / -1;">
                Folder is empty or server connection failed.
            </div>
        <?php endif; ?>
    </div>
</div>

<div id="videoModal" class="modal">
    <div class="player-wrapper">
        <div class="player-header">
            <div class="now-playing" id="nowPlayingTitle"></div>
            <div class="actions">
                <button id="copyLinkBtn" class="btn btn-blue">📋 Copy for VLC</button>
                <a href="#" id="downloadBtn" class="btn" target="_blank" download>⬇️ Download</a>
                <button class="btn btn-red btn-close" onclick="closePlayer()">✖ Close</button>
            </div>
        </div>
        <div class="video-container">
            <video id="mediaPlayer" controls preload="metadata" playsinline>
                Your browser does not support the video tag.
            </video>
        </div>
    </div>
</div>

<script>
    // =========================================
    // SEARCH & SORT LOGIC
    // =========================================
    const searchInput = document.getElementById('searchInput');
    const cards = Array.from(document.querySelectorAll('.card'));
    const grid = document.getElementById('mainGrid');
    const noResults = document.getElementById('noResults');
    const sortBtn = document.getElementById('sortBtn');
    let isAscending = true;

    // Live Search Filter
    searchInput.addEventListener('input', function(e) {
        const query = e.target.value.toLowerCase().trim();
        let visibleCount = 0;

        cards.forEach(card => {
            const name = card.getAttribute('data-name');
            if (name.includes(query)) {
                card.style.display = 'flex';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        noResults.style.display = (visibleCount === 0 && cards.length > 0) ? 'block' : 'none';
    });

    // Sort Logic (A-Z / Z-A)
    sortBtn.addEventListener('click', () => {
        isAscending = !isAscending;
        sortBtn.innerHTML = isAscending ? '↕️ Sort A-Z' : '↕️ Sort Z-A';
        
        cards.sort((a, b) => {
            const nameA = a.getAttribute('data-name');
            const nameB = b.getAttribute('data-name');
            
            if (nameA < nameB) return isAscending ? -1 : 1;
            if (nameA > nameB) return isAscending ? 1 : -1;
            return 0;
        });

        // Re-append to grid in sorted order
        cards.forEach(card => grid.appendChild(card));
        grid.appendChild(noResults); // Keep "no results" element at the bottom
    });

    // =========================================
    // VIDEO PLAYER LOGIC
    // =========================================
    const modal = document.getElementById('videoModal');
    const player = document.getElementById('mediaPlayer');
    const title = document.getElementById('nowPlayingTitle');
    const dlBtn = document.getElementById('downloadBtn');
    const copyBtn = document.getElementById('copyLinkBtn');
    let currentVideoUrl = '';

    function openPlayer(url, name) {
        title.innerText = name;
        dlBtn.href = url;
        currentVideoUrl = url;
        player.src = url; 
        copyBtn.innerText = '📋 Copy for VLC';
        
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        
        player.play().catch(e => { console.log("Auto-play blocked:", e); });
    }

    copyBtn.addEventListener('click', () => {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(currentVideoUrl).then(showCopiedState);
        } else {
            let textArea = document.createElement("textarea");
            textArea.value = currentVideoUrl;
            textArea.style.position = "fixed";
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            try { document.execCommand('copy'); showCopiedState(); } catch (err) {}
            textArea.remove();
        }
    });

    function showCopiedState() {
        copyBtn.innerText = '✅ Copied!';
        setTimeout(() => { copyBtn.innerText = '📋 Copy for VLC'; }, 2000);
    }

    function closePlayer() {
        player.pause();
        player.src = '';
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal.classList.contains('active')) closePlayer();
    });

    modal.addEventListener('click', (e) => {
        if (e.target === modal) closePlayer();
    });
</script>

</body>
</html>