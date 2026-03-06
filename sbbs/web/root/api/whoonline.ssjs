// whoonline.ssjs — Who's Online endpoint
// GET /api/whoonline.ssjs
// Public endpoint — no API key required

load('sbbsdefs.js');
load('nodedefs.js');

function sendJSON(obj, status) {
    if (status) {
        http_reply.status = status;
    }
    http_reply.header['Content-Type'] = 'application/json';
    write(JSON.stringify(obj));
}

function getConnectionType(connection) {
    if (connection === NODE_CONNECTION_TELNET) return 'Telnet';
    if (connection === NODE_CONNECTION_SSH)    return 'SSH';
    if (connection === NODE_CONNECTION_RLOGIN) return 'RLogin';
    if (connection === NODE_CONNECTION_LOCAL)  return 'Local';
    return 'Other';
}

function getActionText(action) {
    if (action >= 0 && action < NodeAction.length) {
        return NodeAction[action];
    }
    return 'online';
}

function main() {
    if (http_request.method !== 'GET') {
        sendJSON({ success: false, error: 'Method not allowed' }, '405 Method Not Allowed');
        return;
    }

    var nodes = [];

    // Loop through BBS nodes
    for (var n = 0; n < system.node_list.length; n++) {
        var node = system.node_list[n];

        // Only include nodes that are in use
        if (node.status !== NODE_INUSE && node.status !== NODE_QUIET) {
            continue;
        }

        // Skip if no user logged in
        if (!node.useron || node.useron < 1) {
            continue;
        }

        var usr;
        try {
            usr = new User(node.useron);
        } catch (e) {
            continue;
        }

        // Skip deleted users
        if (usr.settings & USER_DELETED) {
            continue;
        }

        // Skip anonymous nodes
        if (node.misc & NODE_ANON) {
            continue;
        }

        nodes.push({
            user:       usr.alias,
            action:     getActionText(node.action),
            connection: getConnectionType(node.connection)
        });
    }

    sendJSON({
        success: true,
        nodes:   nodes,
        total:   nodes.length
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
