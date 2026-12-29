<?php
/**
 * Module: GlobalPostShipping
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 8.0+ with cURL and OpenSSL
 * @author      Marcopolo
 * @copyright   2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     1.0.0
 * @updated     12-29-2026
 * @github      https://github.com/CcMarc/GlobalPostShipping
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

/**
 * The window that shows and prints what Stamps.com has made, and what the buttons in a list of it do.
 * The page sets $gpHere, its own file name.
 */
?>
    <?php echo zen_draw_form('gp_act', $gpHere, '', 'post', 'id="gpAct"') . '</form>'; ?>
    <dialog class="gp-viewer" id="gpViewer" aria-label="<?php echo $gpEsc(GLOBALPOST_DOCUMENT_LABEL); ?>">
        <div id="gpFiles"></div>
        <iframe id="gpFrame" title="<?php echo $gpEsc(GLOBALPOST_DOCUMENT_LABEL); ?>"></iframe>
        <div>
            <button type="button" class="btn btn-primary" id="gpPrintFile"><i class="fa-solid fa-print" aria-hidden="true"></i> <?php echo GLOBALPOST_DOCUMENT_PRINT; ?></button>
            <a class="btn btn-default" id="gpOpenFile" target="_blank" rel="noopener"><?php echo GLOBALPOST_DOCUMENT_OPEN; ?></a>
            <button type="button" class="btn btn-default gp-close" id="gpCloseViewer"><?php echo GLOBALPOST_DOCUMENT_CLOSE; ?></button>
        </div>
    </dialog>
    <script>
    var gpPapers = (function () {
        var get = function (id) { return document.getElementById(id); };
        var viewer = get('gpViewer'), frame = get('gpFrame'), leaving = false;

        function send(from, action, more) {
            var data = new FormData(from);
            data.set('action', action);
            Object.keys(more || {}).forEach(function (name) { data.set(name, more[name]); });
            return fetch(from.getAttribute('action'), {method: 'POST', body: data, credentials: 'same-origin'})
                .then(function (answer) { return answer.json(); });
        }

        function printFrame() {
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                // This browser prints a PDF only from its own viewer.
            }
        }

        function open(file, printNow) {
            if (!file.address) {
                var bytes = Uint8Array.from(atob(file.data), function (letter) { return letter.charCodeAt(0); });
                file.address = URL.createObjectURL(new Blob([bytes], {type: file.type}));
            }
            frame.onload = printNow ? function () { setTimeout(printFrame, 400); } : null;
            frame.src = file.address + '#navpanes=0';
            get('gpOpenFile').href = file.address;
        }

        function show(files) {
            var tabs = get('gpFiles');
            tabs.textContent = '';
            tabs.hidden = files.length < 2;
            files.forEach(function (file, i) {
                var tab = document.createElement('button');
                tab.type = 'button';
                tab.className = 'btn btn-default btn-sm';
                tab.textContent = (i + 1) + '. ' + file.name;
                tab.onclick = function () { open(file, false); };
                tabs.appendChild(tab);
            });
            viewer.showModal();
            open(files[0], true);
        }

        function take(answer) {
            leaving = !!answer.reload;
            if (answer.documents && answer.documents.length) {
                show(answer.documents);
            } else if (leaving) {
                location.reload();
            }
            return answer;
        }

        get('gpPrintFile').addEventListener('click', printFrame);
        get('gpCloseViewer').addEventListener('click', function () { viewer.close(); });
        viewer.addEventListener('close', function () {
            frame.src = 'about:blank';
            if (leaving) location.reload();
        });

        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-do]');
            if (!button || (button.dataset.sure && !confirm(button.dataset.sure))) return;
            button.disabled = true;
            send(get('gpAct'), button.dataset.do, {id: button.dataset.id}).then(take).then(function (answer) {
                button.disabled = false;
                if (answer.problem) alert(answer.problem);
            }).catch(function () { location.reload(); });
        });

        return {send: send, take: take};
    })();
    </script>
