<?php
// Tab: Benutzer
// Voraussetzung: $users (Array) ist im aufrufenden Scope gesetzt.
/** @var array $users */

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$baseBookUrl = $protocol . '://' . $_SERVER['HTTP_HOST']
             . rtrim(dirname($_SERVER['PHP_SELF']), '/')
             . '/book.php?token=';
?>
<div class="tab-content active" id="tab-users">
    <div class="add-form">
        <h3>Neuen Benutzer hinzufügen</h3>
        <form id="add-user-form">
            <div class="row-block">
                <div class="row">
                    <div class="label">Name</div>
                    <input class="text-input-big" type="text" name="name" placeholder="Name (z.B. Papa, Mama)" required>
                </div>
                <div class="row">
                    <div class="label">Kürzel</div>
                    <input class="text-input-big" type="text" name="kuerzel" placeholder="Kürzel (z.B. PA)">
                </div>
                <div class="row">
                    <div class="label">E-Mail</div>
                    <input class="text-input-big" type="email" name="email" placeholder="E-Mail (optional)">
                </div>
                <div class="row">
                    <div class="label"></div>
                    <button type="submit" class="btn btn--primary btn--normal">Benutzer hinzufügen</button>
                </div>
            </div>
        </form>
        <div id="add-user-status" class="status-message"></div>
    </div>

    <div class="user-list">
        <?php foreach ($users as $user): ?>
            <?php $userLink = $baseBookUrl . $user['token']; ?>
            <div class="admin-item">
                <div class="user-info">
                    <div>
                        <div class="controls-top">
                            <button class="btn btn--primary btn--small" data-action="edit" data-user-id="<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" onclick="startInlineEdit('<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>')">✏️ editieren</button>
                            <button class="btn btn--secondary btn--small hidden" data-action="cancel" data-user-id="<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" onclick="cancelInlineEdit('<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>')">✏️ Abbruch</button>
                            <button class="btn btn--primary btn--small hidden" data-action="save" data-user-id="<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" disabled title="Speichern" onclick="saveInlineEdit('<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>')">💾 speichern</button>
                            <button class="btn btn--critical btn--small" onclick="deleteUser('<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>')">🗑️ löschen</button>
                        </div>
                        <div class="row-block">
                            <div class="row">
                                <div>Name</div>
                                <input class="text-input-bold" id="user-name-input-<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars($user['name'], ENT_QUOTES) ?>" enterkeyhint="done" autocomplete="off" inputmode="text" disabled>
                            </div>
                            <div class="row">
                                <div>Kürzel</div>
                                <input class="text-input" id="user-kuerzel-input-<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars($user['kuerzel'] ?? '', ENT_QUOTES) ?>" type="text" disabled>
                            </div>
                            <div class="row">
                                <div>E-Mail</div>
                                <input class="text-input" id="user-email-input-<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars($user['email'] ?? '', ENT_QUOTES) ?>" type="email" disabled>
                            </div>
                            <div class="row">
                                <div>Link</div>
                                <input class="text-input disabled" id="user-link-<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars($userLink, ENT_QUOTES) ?>" disabled>
                                <div class="link-actions">
                                    <button class="btn btn--secondary btn--small" data-link="<?= htmlspecialchars($userLink, ENT_QUOTES) ?>" onclick="copyLink(this)">📋 kopieren</button>
                                    <button class="btn btn--secondary btn--small" data-link="<?= htmlspecialchars($userLink, ENT_QUOTES) ?>" onclick="openLink(this)">🔗 öffnen</button>
                                    <button class="btn btn--critical btn--small" onclick="regenerateToken('<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>')">⭮ neuer Link</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="status-message" id="user-status-<?= htmlspecialchars($user['id'], ENT_QUOTES) ?>"></div>
        <?php endforeach; ?>
    </div>
</div>
