<?php
require_once 'config.php';
require_once 'hydration_functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$drink_error = '';
$drink_success = false;
$awarded_badges = [];

// Get today's hydration progress
$today_total = 0;
$daily_goal = 3.0;
$stmt = $mysqli->prepare('SELECT SUM(amount) as total FROM hydration_logs WHERE user_id = ? AND DATE(timestamp) = CURDATE()');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $today_total = $row['total'] ? floatval($row['total']) : 0;
}
$stmt->close();

// Get user settings for daily goal
$stmt = $mysqli->prepare('SELECT goal FROM users WHERE id = ?');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $daily_goal = floatval($row['goal']) ?: 3.0;
}
$stmt->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_drink'])) {
    $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
    
    if ($amount <= 0 || $amount > 5) {
        $drink_error = 'Please enter an amount between 0 and 5 liters.';
    } else {
        // Insert into database
        $stmt = $mysqli->prepare('INSERT INTO hydration_logs (user_id, amount) VALUES (?, ?)');
        $stmt->bind_param('id', $user_id, $amount);
        if ($stmt->execute()) {
            $drink_success = true;
            $today_total += $amount;
            
            // Check for badge achievements
            $badge_result = process_badges_after_drink($mysqli, $user_id, $daily_goal);
            $awarded_badges = $badge_result['awarded'];
            
            // Store awarded badges in session for display
            if (!empty($awarded_badges)) {
                $_SESSION['awarded_badges'] = $awarded_badges;
            }
            
            // Redirect to dashboard after short delay
            header('Refresh: 2; url=dashboard.php');
        } else {
            $drink_error = 'Failed to log drink. Please try again.';
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Drink - Hourglass</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: linear-gradient(135deg, #ecf1f8 0%, #e8f0f7 100%); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; min-height: 100vh; padding: 1rem; }
        
        .add-drink-page { max-width: 680px; margin: 0 auto; }
        .header-back { display: inline-flex; align-items: center; gap: 0.5rem; text-decoration: none; color: var(--aqua); font-weight: 700; margin-bottom: 1.5rem; transition: all 0.2s ease; }
        .header-back:hover { transform: translateX(-3px); }
        
        .progress-card { background: white; border-radius: 18px; padding: 1.5rem; box-shadow: 0 8px 24px rgba(17,90,140,0.12); margin-bottom: 1.2rem; animation: slideInUp 0.4s cubic-bezier(0.16,1,0.3,1); }
        .progress-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
        .progress-header h3 { font-size: 0.95rem; color: var(--text-muted); font-weight: 600; letter-spacing: 0.5px; }
        .progress-stats { display: flex; gap: 2rem; }
        .stat { display: flex; flex-direction: column; }
        .stat-label { font-size: 0.85rem; color: var(--text-muted); font-weight: 500; }
        .stat-value { font-size: 1.6rem; font-weight: 800; color: var(--text-dark); margin-top: 0.2rem; }
        .stat-value.positive { color: #16a34a; }
        
        .progress-bar { background: #f0f4f9; border-radius: 12px; height: 14px; overflow: hidden; margin: 0.8rem 0; }
        .progress-fill { background: linear-gradient(90deg, #4cc1f2, #1b62a1); height: 100%; border-radius: 12px; transition: width 0.4s cubic-bezier(0.16,1,0.3,1); position: relative; }
        .progress-fill::after { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent); animation: shimmer 1.5s infinite; }
        @keyframes shimmer { 0% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }
        
        .add-drink-card { background: white; border-radius: 18px; padding: 2rem; box-shadow: 0 8px 24px rgba(17,90,140,0.12); animation: slideInUp 0.5s cubic-bezier(0.16,1,0.3,1) 0.1s backwards; }
        .add-drink-card h1 { margin: 0 0 1.2rem 0; font-size: 1.5rem; color: var(--text-dark); text-align: center; }
        
        .form-section { margin-bottom: 1.6rem; }
        .form-section label { display: block; margin-bottom: 0.6rem; font-weight: 600; color: var(--text-dark); font-size: 0.95rem; }
        .form-section input { width: 100%; padding: 0.9rem 1rem; border: 2px solid #e0e7f1; border-radius: 12px; font-size: 1rem; transition: all 0.2s ease; background: white; }
        .form-section input:focus { outline: none; border-color: var(--aqua); box-shadow: 0 0 0 4px rgba(76,193,242,0.15); }
        .form-section input::-webkit-outer-spin-button, .form-section input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        
        .quick-presets { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.8rem; margin-top: 0.6rem; }
        .preset { padding: 0.8rem; border: 2px solid #e0e7f1; border-radius: 10px; background: white; cursor: pointer; font-weight: 600; color: var(--text-dark); transition: all 0.2s cubic-bezier(0.16,1,0.3,1); font-size: 0.9rem; }
        .preset:hover { transform: translateY(-2px); border-color: var(--aqua); background: rgba(76,193,242,0.05); box-shadow: 0 4px 12px rgba(76,193,242,0.12); }
        .preset.active { border-color: var(--aqua); background: linear-gradient(135deg, rgba(76,193,242,0.15), rgba(27,98,161,0.1)); box-shadow: 0 4px 16px rgba(76,193,242,0.16); }
        
        .error-msg { color: #c2185b; padding: 0.9rem 1rem; border-radius: 10px; background: #fce8ee; margin-bottom: 1.2rem; font-weight: 500; border-left: 4px solid #c2185b; animation: slideInDown 0.3s ease; }
        .success-msg { color: #1b62a1; padding: 0.9rem 1rem; border-radius: 10px; background: rgba(76,193,242,0.1); margin-bottom: 1.2rem; font-weight: 500; border-left: 4px solid var(--aqua); animation: slideInDown 0.3s ease; }
        
        .form-actions { display: flex; gap: 1rem; margin-top: 1.8rem; }
        .btn-submit, .btn-back { flex: 1; padding: 0.95rem 1.2rem; border: none; border-radius: 12px; font-weight: 700; cursor: pointer; font-size: 0.95rem; transition: all 0.2s ease; }
        .btn-submit { background: linear-gradient(135deg, var(--aqua), var(--deep-blue)); color: white; box-shadow: 0 8px 20px rgba(27,98,161,0.12); }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 12px 30px rgba(27,98,161,0.16); }
        .btn-submit:active { transform: translateY(0); }
        .btn-back { background: #f0f4f9; color: var(--text-dark); border: 1px solid #e0e7f1; text-decoration: none; display: flex; align-items: center; justify-content: center; }
        .btn-back:hover { background: #e6ecf2; }
        
        .validation-msg { font-size: 0.85rem; margin-top: 0.4rem; display: none; font-weight: 500; }
        .validation-msg.show { display: block; animation: slideInUp 0.2s ease; }
        .validation-ok { color: #16a34a; }
        .validation-warn { color: #f59e0b; }
        
        .tips-section { background: rgba(76,193,242,0.08); border-radius: 12px; padding: 1rem; margin-top: 1.5rem; border-left: 4px solid var(--aqua); }
        .tips-section h4 { font-size: 0.9rem; color: var(--text-dark); font-weight: 700; margin-bottom: 0.5rem; }
        .tips-section ul { list-style: none; padding-left: 0; }
        .tips-section li { font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.4rem; display: flex; gap: 0.5rem; }
        .tips-section li::before { content: '✓'; color: var(--aqua); font-weight: 700; flex-shrink: 0; }
        
        @keyframes slideInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes slideInDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        
        @media (max-width: 600px) {
            .add-drink-card { padding: 1.5rem; }
            .progress-stats { gap: 1.5rem; }
            .quick-presets { grid-template-columns: 1fr 1fr 1fr; }
        }
    </style>
</head>
<body style="background: linear-gradient(135deg, #ecf1f8 0%, #e8f0f7 100%);">
    <div class="add-drink-page">
        <a href="dashboard.php" class="header-back">← Back</a>
        
        <!-- Progress Card -->
        <div class="progress-card">
            <div class="progress-header">
                <h3>TODAY'S HYDRATION</h3>
            </div>
            <div class="progress-stats">
                <div class="stat">
                    <span class="stat-label">Consumed</span>
                    <span class="stat-value"><?php echo number_format($today_total, 2); ?>L</span>
                </div>
                <div class="stat">
                    <span class="stat-label">Goal</span>
                    <span class="stat-value"><?php echo number_format($daily_goal, 1); ?>L</span>
                </div>
                <div class="stat">
                    <span class="stat-label">Remaining</span>
                    <span class="stat-value <?php echo ($today_total >= $daily_goal) ? 'positive' : ''; ?>">
                        <?php echo number_format(max(0, $daily_goal - $today_total), 2); ?>L
                    </span>
                </div>
            </div>
            <div class="progress-bar">
                <div class="progress-fill" style="width: <?php echo min(100, ($today_total / $daily_goal) * 100); ?>%"></div>
            </div>
            <?php if ($today_total >= $daily_goal): ?>
                <div style="text-align: center; color: #16a34a; font-weight: 700; font-size: 0.9rem; margin-top: 0.6rem;">
                    ✓ Daily goal reached! Keep it up! 🎉
                </div>
            <?php endif; ?>
        </div>

        <div class="add-drink-card">
            <h1>💧 Log Your Drink</h1>

            <?php if ($drink_success): ?>
                <div class="success-msg">✓ Drink logged successfully! Redirecting...</div>
                
                <?php if (!empty($awarded_badges)): ?>
                    <div style="margin-top: 1.5rem;">
                        <div style="text-align: center; font-weight: 700; color: #f59e0b; margin-bottom: 1rem;">
                            🎉 ACHIEVEMENT UNLOCKED! 🎉
                        </div>
                        <?php foreach ($awarded_badges as $badge): ?>
                            <div style="background: linear-gradient(135deg, #fbbf24, #f59e0b); border-radius: 12px; padding: 1.2rem; margin-bottom: 0.8rem; color: white; box-shadow: 0 8px 24px rgba(245, 158, 11, 0.3);">
                                <div style="font-weight: 700; font-size: 1.1rem;">⭐ <?php echo htmlspecialchars($badge['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="font-size: 0.9rem; margin-top: 0.4rem; opacity: 0.95;">
                                    <?php echo htmlspecialchars($badge['description'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div style="font-weight: 700; margin-top: 0.6rem; font-size: 1rem;">
                                    +<?php echo intval($badge['points']); ?> Points
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php elseif ($drink_error): ?>
                <div class="error-msg">⚠️ <?php echo htmlspecialchars($drink_error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form method="POST" id="addDrinkForm">
                <div class="form-section">
                    <label>Quick Select</label>
                    <div class="quick-presets">
                        <button type="button" class="preset" data-amount="0.25" onclick="selectPreset(this)">250ml</button>
                        <button type="button" class="preset" data-amount="0.5" onclick="selectPreset(this)">500ml</button>
                        <button type="button" class="preset" data-amount="0.75" onclick="selectPreset(this)">750ml</button>
                    </div>
                </div>

                <div class="form-section">
                    <label for="amount">Custom Amount (Liters)</label>
                    <input 
                        type="number" 
                        id="amount" 
                        name="amount" 
                        placeholder="e.g., 0.5" 
                        step="0.1" 
                        min="0" 
                        max="5" 
                        required 
                        oninput="validateAmount(this)"
                    />
                    <div id="validationMsg" class="validation-msg"></div>
                </div>

                <div class="form-actions">
                    <a href="dashboard.php" class="btn-back">← Back</a>
                    <button type="submit" name="add_drink" class="btn-submit">Add Drink</button>
                </div>
            </form>
            
            <div class="tips-section">
                <h4>💡 Hydration Tips</h4>
                <ul>
                    <li>Drink when you feel thirsty</li>
                    <li>Aim for 2L per day</li>
                    <li>Drink with meals</li>
                </ul>
            </div>
        </div>
    </div>

    <script>
        function selectPreset(btn) {
            const amount = btn.getAttribute('data-amount');
            document.getElementById('amount').value = amount;
            document.querySelectorAll('.preset').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            validateAmount(document.getElementById('amount'));
        }

        function validateAmount(input) {
            const val = parseFloat(input.value);
            const msg = document.getElementById('validationMsg');
            
            if (!input.value || val <= 0) {
                msg.textContent = '💧 Enter amount greater than 0';
                msg.className = 'validation-msg show validation-warn';
            } else if (val > 5) {
                msg.textContent = '⚠️ Max recommended 5L';
                msg.className = 'validation-msg show validation-warn';
            } else {
                msg.textContent = '✓ Perfect amount';
                msg.className = 'validation-msg show validation-ok';
            }
        }

        // Auto-focus amount on load
        window.addEventListener('load', function() {
            document.getElementById('amount').focus();
        });
    </script>
</body>
</html>
