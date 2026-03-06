// quote.ssjs — Get a single message for quoting
// GET /api/quote.ssjs?sub=<sub_code>&msg_number=<N>

load('sbbsdefs.js');

// Strip chars that break JSON/UTF-8: control chars and CP437 high bytes from network messages
function sanitizeForJSON(str) {
    if (!str) return '';
    var out = '';
    for (var i = 0; i < str.length; i++) {
        var c = str.charCodeAt(i);
        // Keep Ctrl-A (1, Synchronet color codes), tab (9), LF (10), CR (13), printable ASCII (32-126)
        if (c === 1 || c === 9 || c === 10 || c === 13 || (c >= 32 && c <= 126)) {
            out += str.charAt(i);
        }
    }
    return out;
}

function sendJSON(obj, status) {
    if (status) {
        http_reply.status = status;
    }
    http_reply.header['Content-Type'] = 'application/json';
    write(JSON.stringify(obj));
}

function main() {
    if (http_request.method !== 'GET') {
        sendJSON({ success: false, error: 'Method not allowed' }, '405 Method Not Allowed');
        return;
    }

    var sub = http_request.query.sub;
    if (!sub || !sub[0]) {
        sendJSON({ success: false, error: 'Missing required parameter: sub' }, '400 Bad Request');
        return;
    }
    sub = sub[0];

    var msgNumParam = http_request.query.msg_number;
    if (!msgNumParam || !msgNumParam[0]) {
        sendJSON({ success: false, error: 'Missing required parameter: msg_number' }, '400 Bad Request');
        return;
    }
    var msgNumber = parseInt(msgNumParam[0], 10);
    if (isNaN(msgNumber) || msgNumber <= 0) {
        sendJSON({ success: false, error: 'Invalid msg_number' }, '400 Bad Request');
        return;
    }

    var msgbase = new MsgBase(sub);
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open message base: ' + sub }, '404 Not Found');
        return;
    }

    try {
        var hdr = msgbase.get_msg_header(false, msgNumber, false);
        if (!hdr || (hdr.attr & MSG_DELETE)) {
            sendJSON({ success: false, error: 'Message not found' }, '404 Not Found');
            return;
        }

        var body = msgbase.get_msg_body(false, msgNumber);

        sendJSON({
            success: true,
            from: hdr.from,
            date: hdr.when_written_time,
            body: sanitizeForJSON(body)
        });
    } finally {
        msgbase.close();
    }
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
