(function () {
    'use strict';

    var POLL_INTERVAL = 30000; // 30 seconds
    var container = null;

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    function badgeLabel(connection) {
        if (connection === 'Telnet') return 'T';
        if (connection === 'SSH')    return 'S';
        if (connection === 'Web')    return 'W';
        return 'O';
    }

    function badgeClass(connection) {
        if (connection === 'Telnet') return 'badge-telnet';
        if (connection === 'SSH')    return 'badge-ssh';
        if (connection === 'Web')    return 'badge-web';
        return 'badge-other';
    }

    function renderUserEntry(user, action, connection) {
        var badge = '<span class="online-badge ' + badgeClass(connection) + '">'
            + badgeLabel(connection) + '</span>';
        return '<div class="online-user">'
            + badge
            + ' <a href="/user/' + encodeURIComponent(user) + '" class="online-name">'
            + escapeHtml(user) + '</a>'
            + '<span class="online-action">' + escapeHtml(action) + '</span>'
            + '</div>';
    }

    function renderUsers(data) {
        if (!container) return;

        var html = '';
        var nodes    = data.nodes || [];
        var webUsers = data.web_users || [];
        var total    = data.total || 0;

        if (nodes.length === 0 && webUsers.length === 0) {
            html = '<p class="online-empty">No one online</p>';
        } else {
            for (var i = 0; i < nodes.length; i++) {
                html += renderUserEntry(nodes[i].user, nodes[i].action, nodes[i].connection);
            }
            for (var j = 0; j < webUsers.length; j++) {
                html += renderUserEntry(webUsers[j].user, webUsers[j].action, 'Web');
            }
        }

        html += '<div class="online-total">' + total + ' online</div>';
        container.innerHTML = html;
    }

    function fetchWhosOnline() {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', '/api/whoonline', true);
        xhr.timeout = 8000;
        xhr.onload = function () {
            if (xhr.status === 200) {
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (data.success) {
                        renderUsers(data);
                    }
                } catch (e) {
                    // Silently ignore parse errors
                }
            }
        };
        xhr.onerror = function () {};
        xhr.ontimeout = function () {};
        xhr.send();
    }

    function init() {
        container = document.getElementById('whos-online');
        if (!container) return;

        fetchWhosOnline();
        setInterval(fetchWhosOnline, POLL_INTERVAL);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
