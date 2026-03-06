// auth.ssjs — Authentication endpoint
// POST /api/auth.ssjs
// Body: { "handle": "...", "password": "..." }
// Header: X-API-Key: <key>

load('sbbsdefs.js');

function loadApiKey() {
    var f = new File(system.ctrl_dir + 'api_config.ini');
    if (!f.open('r')) return '';
    var key = f.iniGetValue('api', 'key', '');
    f.close();
    return key;
}
var API_KEY = loadApiKey();

function sendJSON(obj, status) {
    if (status) {
        http_reply.status = status;
    }
    http_reply.header['Content-Type'] = 'application/json';
    write(JSON.stringify(obj));
}

function main() {
    if (http_request.method !== 'POST') {
        sendJSON({ success: false, error: 'Method not allowed' }, '405 Method Not Allowed');
        return;
    }

    // Validate API key
    var apiKey = http_request.header['x-api-key'];
    if (!apiKey || apiKey !== API_KEY) {
        sendJSON({ success: false, error: 'Invalid API key' }, '403 Forbidden');
        return;
    }

    // Parse request body
    var body;
    try {
        body = JSON.parse(http_request.post_data);
    } catch (e) {
        sendJSON({ success: false, error: 'Invalid JSON body' }, '400 Bad Request');
        return;
    }

    if (!body.handle || !body.password) {
        sendJSON({ success: false, error: 'Missing handle or password' }, '400 Bad Request');
        return;
    }

    // Look up user
    var userNum = system.matchuser(body.handle);
    if (userNum === 0) {
        sendJSON({ success: false, error: 'Invalid credentials' });
        return;
    }

    // Check user is not deleted
    var usr = new User(userNum);
    if (usr.settings & USER_DELETED) {
        sendJSON({ success: false, error: 'Invalid credentials' });
        return;
    }

    // Authenticate
    if (!login(usr.alias, body.password)) {
        sendJSON({ success: false, error: 'Invalid credentials' });
        return;
    }

    sendJSON({
        success: true,
        user_id: usr.number,
        handle: usr.alias,
        level: usr.security.level
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
