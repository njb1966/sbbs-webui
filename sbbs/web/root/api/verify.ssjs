// verify.ssjs — Email verification endpoint
// GET /api/verify.ssjs?token=X

load('sbbsdefs.js');

function sendJSON(obj, status) {
    if (status) {
        http_reply.status = status;
    }
    http_reply.header['Content-Type'] = 'application/json';
    write(JSON.stringify(obj));
}

function main() {
    var token = http_request.query.token;
    if (token) token = token[0];

    if (!token || !/^[0-9a-f]{64}$/.test(token)) {
        sendJSON({ success: false, error: 'Invalid verification token' }, '400 Bad Request');
        return;
    }

    var tokenFile = system.data_dir + 'verify_tokens/' + token + '.json';
    var f = new File(tokenFile);
    if (!f.open('r')) {
        sendJSON({ success: false, error: 'Token not found or already used' }, '404 Not Found');
        return;
    }

    var data;
    try {
        data = JSON.parse(f.read());
    } catch (e) {
        f.close();
        sendJSON({ success: false, error: 'Corrupt token data' }, '500 Internal Server Error');
        return;
    }
    f.close();

    // Check expiry (24 hours)
    var now = Math.floor(Date.now() / 1000);
    if (now - data.created > 86400) {
        file_remove(tokenFile);
        sendJSON({ success: false, error: 'Verification token has expired' }, '410 Gone');
        return;
    }

    // Load user and set validated level
    var usr = new User(data.user_id);
    if (!usr || !usr.number) {
        file_remove(tokenFile);
        sendJSON({ success: false, error: 'User not found' }, '404 Not Found');
        return;
    }

    usr.security.level = 60;

    // Delete token file (one-time use)
    file_remove(tokenFile);

    sendJSON({ success: true });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
