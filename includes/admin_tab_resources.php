<?php
// Tab: Parkplätze
// Voraussetzung: $users (Array) und $resources (Array) sind im aufrufenden Scope gesetzt.
/** @var array $users */
/** @var array $resources */
?>
<div class="tab-content active" id="tab-resources">
    <div class="add-form">
        <h3>Neue Ressource hinzufügen</h3>
        <form id="add-resource-form" enctype="multipart/form-data">
            <div class="row-block">
                <div class="row">
                    <div class="label">Name</div>
                    <input class="text-input-big" type="text" name="name" placeholder="Name (z.B. P1)" required>
                </div>
                <div class="row">
                    <div class="label">Buchbar ab</div>
                    <input class="text-input-big" type="date" name="bookable_from">
                </div>
                <div class="row">
                    <div class="label">Buchbar bis</div>
                    <input class="text-input-big" type="date" name="bookable_to">
                </div>
                <div class="row">
                    <div class="label">Hauptnutzer</div>
                    <select class="text-input-big" name="main_user">
                        <option value="">-</option>
                        <?php foreach ($users as $u): ?>
                            <?php $label = (isset($u['kuerzel']) && $u['kuerzel'] !== '') ? '(' . $u['kuerzel'] . ') ' . $u['name'] : $u['name']; ?>
                            <option value="<?= htmlspecialchars($u['id'], ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="label">Barrierefrei</div>
                    <input type="checkbox" name="barrier_free" value="1">
                </div>
                <div class="row">
                    <div class="label">E-Ladestation</div>
                    <input type="checkbox" name="e_charging" value="1">
                </div>
                <div class="row">
                    <div class="label"></div>
                    <button type="submit" class="btn btn--primary btn--normal">Ressource hinzufügen</button>
                </div>
            </div>
        </form>
        <div class="status-message" id="add-resource-status"></div>
    </div>

    <div class="resource-list">
        <?php foreach ($resources as $resource): ?>
            <div class="admin-item" data-resource-id="<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>">
                <div class="resource-placeholder">🅿️</div>

                <div class="resource-info" style="flex:1;">
                    <div class="controls-top">
                        <button class="btn btn--primary btn--small" data-action="edit" data-resource-id="<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" onclick="startResourceEdit('<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>')">✏️ Bearbeiten</button>
                        <button class="btn btn--secondary btn--small hidden" data-action="cancel" data-resource-id="<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" onclick="cancelResourceEdit('<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>')">Abbruch</button>
                        <button class="btn btn--primary btn--small hidden" data-action="save" data-resource-id="<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" disabled title="Speichern" onclick="saveResourceEdit('<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>')">💾 speichern</button>
                        <button class="btn btn--critical btn--small" onclick="deleteResource('<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>')">🗑️ löschen</button>
                    </div>

                    <div class="row-block">
                        <div class="row">
                            <div>Name</div>
                            <input class="text-input-bold" id="resource-name-input-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars($resource['name'], ENT_QUOTES) ?>" disabled>
                        </div>
                        <div class="row">
                            <div>Buchbar ab</div>
                            <input class="text-input" type="date" id="resource-bookable-from-input-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars((string)($resource['bookable_from'] ?? ''), ENT_QUOTES) ?>" disabled>
                        </div>
                        <div class="row">
                            <div>Buchbar bis</div>
                            <input class="text-input" type="date" id="resource-bookable-to-input-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" value="<?= htmlspecialchars((string)($resource['bookable_to'] ?? ''), ENT_QUOTES) ?>" disabled>
                        </div>
                        <div class="row">
                            <div>Hauptnutzer</div>
                            <select class="text-input" id="resource-main-user-input-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" disabled>
                                <option value="">-</option>
                                <?php foreach ($users as $u): ?>
                                    <?php $optLabel = (isset($u['kuerzel']) && $u['kuerzel'] !== '') ? '(' . $u['kuerzel'] . ') ' . $u['name'] : $u['name']; ?>
                                    <option value="<?= htmlspecialchars($u['id'], ENT_QUOTES) ?>" <?= isset($resource['main_user']) && $resource['main_user'] == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($optLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div>Barrierefrei</div>
                            <input type="checkbox" id="resource-barrier-input-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" <?= !empty($resource['barrier_free']) ? 'checked' : '' ?> disabled>
                        </div>
                        <div class="row">
                            <div>E-Ladestation</div>
                            <input type="checkbox" id="resource-echarge-input-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>" <?= !empty($resource['e_charging']) ? 'checked' : '' ?> disabled>
                        </div>
                    </div>
                </div>
            </div>
            <div class="status-message" id="resource-status-<?= htmlspecialchars($resource['id'], ENT_QUOTES) ?>"></div>
        <?php endforeach; ?>
    </div>
</div>
