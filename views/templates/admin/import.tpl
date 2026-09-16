{**
 * Copyright since 2024 Beassisted
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 *
 * @author    Beassisted
 * @copyright Copyright (c) 2024-present Beassisted
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *}

{*
 * LinkBay manual import page.
 *}

{if !$is_connected}
    <div class="alert alert-warning">{$error|escape:'html':'UTF-8'}</div>
{else}
    {if $error}
        <div class="alert alert-danger">{$error|escape:'html':'UTF-8'}</div>
    {/if}

    {if $queue_pending > 0}
        <div class="alert alert-info">{$labels.queue_notice|replace:'%pending%':$queue_pending|escape:'html':'UTF-8'}</div>
    {/if}

    <div id="linkbay-progress" class="card linkbay-panel" {if $queue_pending <= 0}style="display:none"{/if}>
        <div class="card-header">{$labels.progress_title|escape:'html':'UTF-8'}</div>
        <div class="card-body">
            <div class="progress mb-2">
                <div id="linkbay-progress-bar" class="progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" style="width:0%"></div>
            </div>
            <p class="mb-1" id="linkbay-progress-text"></p>
            <p class="mb-0 text-muted" id="linkbay-progress-detail"></p>
        </div>
    </div>

    <div class="card linkbay-panel">
        <div class="card-header">{$labels.categories|escape:'html':'UTF-8'}</div>
        <div class="card-body">
            <div class="form-group">
                <select id="linkbay-category-select" class="form-control" style="max-width: 480px;"
                        data-link="{$controller_link|escape:'html':'UTF-8'}">
                    <option value="" {if $current_category <= 0 && !$show_all}selected{/if}>{$labels.choose_category|escape:'html':'UTF-8'}</option>
                    <option value="all" {if $show_all}selected{/if}>{$labels.all_categories|escape:'html':'UTF-8'}</option>
                    {if $current_category > 0}
                        <option value="{$parent_category|intval}">← {$labels.back|escape:'html':'UTF-8'}</option>
                    {/if}
                    {foreach $categories as $category}
                        <option value="{$category.id|escape:'html':'UTF-8'}" {if $current_category == $category.id}selected{/if}>
                            {$category.name|escape:'html':'UTF-8'}{if $category.leaf} · {$labels.leaf|escape:'html':'UTF-8'}{/if}
                        </option>
                    {/foreach}
                </select>
            </div>
        </div>
    </div>

    <div class="card linkbay-panel">
        <div class="card-header">{$labels.listings|escape:'html':'UTF-8'}</div>
        <div class="card-body">
            {if $current_category > 0 && $current_category_name}
                <p class="text-muted mb-3">{$labels.browsing|replace:'%name%':$current_category_name|escape:'html':'UTF-8'}</p>
            {/if}

            {if $current_category <= 0 && !$show_all}
                <p class="text-muted">{$labels.choose_category_hint|escape:'html':'UTF-8'}</p>
            {elseif empty($listings)}
                <p class="text-muted">{$labels.no_listings|escape:'html':'UTF-8'}</p>
            {else}
                <form method="post" action="{$controller_link|escape:'html':'UTF-8'}">
                    <input type="hidden" name="token" value="{$csrf_token|escape:'html':'UTF-8'}">
                    <table class="table table-striped linkbay-table">
                        <thead>
                            <tr>
                                <th>
                                    <input type="checkbox" id="linkbay-select-all" aria-label="{$labels.select_all|escape:'html':'UTF-8'}">
                                    <label for="linkbay-select-all" class="mb-0 ml-1">{$labels.select_all|escape:'html':'UTF-8'}</label>
                                </th>
                                <th>{$labels.title_col|escape:'html':'UTF-8'}</th>
                                <th>{$labels.price|escape:'html':'UTF-8'}</th>
                                <th>{$labels.quantity|escape:'html':'UTF-8'}</th>
                                <th>{$labels.category|escape:'html':'UTF-8'}</th>
                                <th>{$labels.marketplace|escape:'html':'UTF-8'}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {foreach $listings as $listing}
                                <tr>
                                    <td><input type="checkbox" name="item_ids[]" value="{$listing.item_id|escape:'html':'UTF-8'}"></td>
                                    <td>{$listing.title|escape:'html':'UTF-8'}</td>
                                    <td>{$listing.price|escape:'html':'UTF-8'}</td>
                                    <td>{$listing.quantity|escape:'html':'UTF-8'}</td>
                                    <td>{$listing.category_name|escape:'html':'UTF-8'}</td>
                                    <td><span class="badge badge-secondary">{$listing.marketplace_id|escape:'html':'UTF-8'}</span></td>
                                </tr>
                            {/foreach}
                        </tbody>
                    </table>
                    <button type="submit" name="submitLinkBayImport" class="btn btn-primary">{$labels.import_selected|escape:'html':'UTF-8'}</button>
                </form>
            {/if}
        </div>
    </div>

    <script>
        (function () {
            var select = document.getElementById('linkbay-category-select');
            if (!select) {
                return;
            }
            select.addEventListener('change', function () {
                var base = this.getAttribute('data-link');
                window.location = this.value === ''
                    ? base
                    : base + '&category=' + encodeURIComponent(this.value);
            });
        })();
    </script>
    <script>
        (function () {
            var selectAll = document.getElementById('linkbay-select-all');
            if (!selectAll) {
                return;
            }
            selectAll.addEventListener('change', function () {
                var boxes = document.querySelectorAll('input[name="item_ids[]"]');
                for (var i = 0; i < boxes.length; i++) {
                    boxes[i].checked = selectAll.checked;
                }
            });
        })();
    </script>
    <script type="application/json" id="linkbay-progress-i18n">{$progress_i18n_json|escape:'html':'UTF-8'}</script>
    <script>
        window.linkbayProgress = {
            url: '{$progress_url|escape:'javascript':'UTF-8'}',
            i18n: (function () {
                var el = document.getElementById('linkbay-progress-i18n');
                if (!el) {
                    return {};
                }
                try {
                    return JSON.parse(el.textContent);
                } catch (e) {
                    return {};
                }
            })()
        };
    </script>
    <script>
        (function () {
            if (!window.linkbayProgress || !window.linkbayProgress.url) {
                return;
            }
            var box = document.getElementById('linkbay-progress');
            var bar = document.getElementById('linkbay-progress-bar');
            var text = document.getElementById('linkbay-progress-text');
            var detail = document.getElementById('linkbay-progress-detail');
            if (!box || !bar) {
                return;
            }
            var i18n = window.linkbayProgress.i18n || {};

            function render(p) {
                var total = p.total || 0;
                var processed = p.processed || 0;
                var pct = total > 0 ? Math.min(100, Math.round(processed * 100 / total)) : 0;
                bar.style.width = pct + '%';
                bar.setAttribute('aria-valuenow', String(pct));

                text.textContent = (i18n.processed || 'Processed') + ': ' + processed + ' / ' + (i18n.total || 'Total') + ': ' + total
                    + ' - ' + (i18n.created || 'Created') + ': ' + (p.imported || 0)
                    + ', ' + (i18n.updated || 'Updated') + ': ' + (p.updated || 0)
                    + ', ' + (i18n.skipped || 'Skipped') + ': ' + (p.skipped || 0)
                    + ', ' + (i18n.remaining || 'Remaining') + ': ' + (p.remaining || 0);

                var phase = p.phase || 'idle';
                if (phase === 'done') {
                    detail.textContent = i18n.done || 'Import completed';
                    bar.className = 'progress-bar bg-success';
                } else if (phase === 'waiting') {
                    detail.textContent = (i18n.waiting || 'Waiting for the next background run…') + ' (' + (p.remaining || 0) + ' ' + (i18n.remaining || 'remaining') + ')';
                } else if (phase === 'fetch') {
                    detail.textContent = i18n.phase_fetch || '';
                } else if (phase === 'import') {
                    detail.textContent = (i18n.current || 'Current listing') + ': ' + (p.current || '') + ' - ' + (i18n.phase_import || '');
                } else {
                    detail.textContent = i18n.idle || '';
                }

                if (total > 0 || phase === 'done') {
                    box.style.display = '';
                }
            }

            function poll() {
                fetch(window.linkbayProgress.url, { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        var p = (data && data.progress) ? data.progress : {};
                        render(p);
                        var phase = p.phase || 'idle';
                        if (phase === 'done' || (phase === 'idle' && !p.total)) {
                            return; // stop polling
                        }
                        window.setTimeout(poll, (phase === 'waiting' || phase === 'idle') ? 4000 : 1500);
                    })
                    .catch(function () {
                        window.setTimeout(poll, 5000);
                    });
            }

            poll();
        })();
    </script>
{/if}
