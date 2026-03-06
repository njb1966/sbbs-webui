// register.ssjs — User registration endpoint
// POST /api/register.ssjs
// Body: { "handle": "...", "password": "...", "email": "..." }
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

function generateToken() {
    var chars = '0123456789abcdef';
    var token = '';
    for (var i = 0; i < 64; i++) {
        token += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return token;
}

function main() {
    if (http_request.method !== 'POST') {
        sendJSON({ success: false, error: 'Method not allowed' }, '405 Method Not Allowed');
        return;
    }

    var apiKey = http_request.header['x-api-key'];
    if (!apiKey || apiKey !== API_KEY) {
        sendJSON({ success: false, error: 'Invalid API key' }, '403 Forbidden');
        return;
    }

    var body;
    try {
        body = JSON.parse(http_request.post_data);
    } catch (e) {
        sendJSON({ success: false, error: 'Invalid JSON body' }, '400 Bad Request');
        return;
    }

    // Validate handle
    var handle = body.handle ? String(body.handle).trim() : '';
    if (handle.length < 2 || handle.length > 25) {
        sendJSON({ success: false, error: 'Handle must be 2-25 characters' }, '400 Bad Request');
        return;
    }
    if (!/^[a-zA-Z0-9_ -]+$/.test(handle)) {
        sendJSON({ success: false, error: 'Handle contains invalid characters' }, '400 Bad Request');
        return;
    }

    // Check banned names
    if (system.trashcan('name', handle)) {
        sendJSON({ success: false, error: 'That handle is not allowed' }, '400 Bad Request');
        return;
    }

    // Check duplicate
    if (system.matchuser(handle) !== 0) {
        sendJSON({ success: false, error: 'That handle is already taken' }, '400 Bad Request');
        return;
    }

    // Validate password
    var password = body.password ? String(body.password) : '';
    if (password.length < 4 || password.length > 32) {
        sendJSON({ success: false, error: 'Password must be 4-32 characters' }, '400 Bad Request');
        return;
    }

    // Validate email
    var email = body.email ? String(body.email).trim() : '';
    if (!email || email.indexOf('@') < 1 || email.indexOf('.') < 3) {
        sendJSON({ success: false, error: 'A valid email address is required' }, '400 Bad Request');
        return;
    }

    // Create user — security level defaults to newuser level (50)
    var usr = system.new_user(handle);
    if (!usr || !usr.number) {
        sendJSON({ success: false, error: 'Failed to create user account' }, '500 Internal Server Error');
        return;
    }

    usr.security.password = password;
    usr.netmail = email;
    var userNum = usr.number;

    // Generate verification token
    var token = generateToken();
    var tokenDir = system.data_dir + 'verify_tokens/';
    var tokenFile = tokenDir + token + '.json';

    var f = new File(tokenFile);
    if (!f.open('w')) {
        sendJSON({ success: false, error: 'Failed to create verification token' }, '500 Internal Server Error');
        return;
    }
    f.write(JSON.stringify({
        user_id: userNum,
        email: email,
        created: Math.floor(Date.now() / 1000)
    }));
    f.close();

    sendJSON({
        success: true,
        user_id: userNum,
        verify_token: token
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
