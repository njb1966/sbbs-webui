// mail.ssjs — Private mail API
// POST /api/mail.ssjs
// Body: { "action": "inbox|read|send|unread_count", ... }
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

    if (!body.action) {
        sendJSON({ success: false, error: 'Missing required field: action' }, '400 Bad Request');
        return;
    }

    switch (body.action) {
        case 'inbox':
            handleInbox(body);
            break;
        case 'read':
            handleRead(body);
            break;
        case 'send':
            handleSend(body);
            break;
        case 'unread_count':
            handleUnreadCount(body);
            break;
        case 'delete':
            handleDelete(body);
            break;
        default:
            sendJSON({ success: false, error: 'Unknown action: ' + body.action }, '400 Bad Request');
    }
}

function handleInbox(body) {
    if (!body.user_id || typeof body.user_id !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: user_id' }, '400 Bad Request');
        return;
    }

    var msgbase = new MsgBase('mail');
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open mail base' }, '500 Internal Server Error');
        return;
    }

    try {
        var hdrs = msgbase.get_all_msg_headers(true);
        var messages = [];
        var unread_count = 0;
        var userIdStr = String(body.user_id);

        for (var key in hdrs) {
            var hdr = hdrs[key];

            // Skip deleted messages
            if (hdr.attr & MSG_DELETE) continue;

            // Only messages addressed to this user
            if (String(hdr.to_ext) !== userIdStr) continue;

            var isRead = (hdr.attr & MSG_READ) ? true : false;
            if (!isRead) unread_count++;

            messages.push({
                number: hdr.number,
                from: hdr.from,
                subject: hdr.subject,
                date: hdr.when_written_time,
                read: isRead
            });
        }

        // Sort newest first
        messages.sort(function(a, b) { return b.date - a.date; });

        sendJSON({
            success: true,
            messages: messages,
            unread_count: unread_count
        });
    } finally {
        msgbase.close();
    }
}

function handleRead(body) {
    if (!body.user_id || typeof body.user_id !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: user_id' }, '400 Bad Request');
        return;
    }
    if (!body.msg_number || typeof body.msg_number !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: msg_number' }, '400 Bad Request');
        return;
    }

    var msgbase = new MsgBase('mail');
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open mail base' }, '500 Internal Server Error');
        return;
    }

    try {
        // Use get_all_msg_headers to find the message (proven approach for mail base)
        var hdrs = msgbase.get_all_msg_headers(true);
        if (!hdrs) {
            sendJSON({ success: false, error: 'Message not found' }, '404 Not Found');
            return;
        }

        var hdr = hdrs[body.msg_number];
        if (!hdr) {
            sendJSON({ success: false, error: 'Message not found' }, '404 Not Found');
            return;
        }

        // Verify this message belongs to the requesting user
        if (String(hdr.to_ext) !== String(body.user_id)) {
            sendJSON({ success: false, error: 'Access denied' }, '403 Forbidden');
            return;
        }

        // Skip deleted
        if (hdr.attr & MSG_DELETE) {
            sendJSON({ success: false, error: 'Message not found' }, '404 Not Found');
            return;
        }

        // Mark as read
        if (!(hdr.attr & MSG_READ)) {
            try {
                // Third arg = false disables "expanded fields" which put_msg_header rejects
                var rawHdr = msgbase.get_msg_header(false, hdr.number, false);
                if (rawHdr) {
                    rawHdr.attr |= MSG_READ;
                    msgbase.put_msg_header(false, hdr.number, rawHdr);
                }
            } catch (e) {
                // Non-fatal
            }
        }

        var msgBody = msgbase.get_msg_body(false, hdr.number);

        sendJSON({
            success: true,
            message: {
                number: hdr.number,
                from: hdr.from,
                subject: hdr.subject,
                date: hdr.when_written_time,
                body: msgBody || ''
            }
        });
    } finally {
        msgbase.close();
    }
}

function handleSend(body) {
    if (!body.from_user_id || typeof body.from_user_id !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: from_user_id' }, '400 Bad Request');
        return;
    }
    if (!body.to_handle || typeof body.to_handle !== 'string' || !body.to_handle.trim()) {
        sendJSON({ success: false, error: 'Missing or invalid field: to_handle' }, '400 Bad Request');
        return;
    }
    if (!body.subject || typeof body.subject !== 'string' || !body.subject.trim()) {
        sendJSON({ success: false, error: 'Missing or invalid field: subject' }, '400 Bad Request');
        return;
    }
    if (!body.body || typeof body.body !== 'string' || !body.body.trim()) {
        sendJSON({ success: false, error: 'Missing or invalid field: body' }, '400 Bad Request');
        return;
    }

    // Enforce max lengths
    var subject = body.subject.trim();
    var msgBody = body.body.trim();
    if (subject.length > 140) {
        sendJSON({ success: false, error: 'Subject must be 140 characters or fewer' }, '400 Bad Request');
        return;
    }
    if (msgBody.length > 8000) {
        sendJSON({ success: false, error: 'Message body must be 8000 characters or fewer' }, '400 Bad Request');
        return;
    }

    // Validate sender
    var fromUser = new User(body.from_user_id);
    if (!fromUser || !fromUser.number) {
        sendJSON({ success: false, error: 'Sender not found' }, '404 Not Found');
        return;
    }
    if (fromUser.settings & USER_DELETED) {
        sendJSON({ success: false, error: 'Sender account is deleted' }, '403 Forbidden');
        return;
    }
    if (fromUser.security.level < 60) {
        sendJSON({ success: false, error: 'Account not yet validated' }, '403 Forbidden');
        return;
    }

    // Validate recipient
    var toHandle = body.to_handle.trim();
    var toUserNum = system.matchuser(toHandle);
    if (toUserNum === 0) {
        sendJSON({ success: false, error: 'Recipient not found: ' + toHandle }, '404 Not Found');
        return;
    }

    // Rate limiting: 10 messages per hour per sender
    var rateDir = system.data_dir + 'mailrate/';
    var rateFile = rateDir + body.from_user_id + '.json';
    var now = time();

    // Ensure rate limit directory exists
    if (!file_isdir(rateDir)) {
        mkdir(rateDir);
    }

    var rateData = { count: 0, window_start: now };
    if (file_exists(rateFile)) {
        try {
            var rateRaw = new File(rateFile);
            if (rateRaw.open('r')) {
                var rateContent = rateRaw.read();
                rateRaw.close();
                rateData = JSON.parse(rateContent);
            }
        } catch (e) {
            rateData = { count: 0, window_start: now };
        }
    }

    // Reset window if older than 1 hour
    if (now - rateData.window_start > 3600) {
        rateData = { count: 0, window_start: now };
    }

    if (rateData.count >= 10) {
        sendJSON({ success: false, error: 'Rate limit exceeded. Max 10 messages per hour.' }, '429 Too Many Requests');
        return;
    }

    // Open mail base and save
    var msgbase = new MsgBase('mail');
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open mail base' }, '500 Internal Server Error');
        return;
    }

    try {
        var hdr = {
            to: toHandle,
            to_ext: String(toUserNum),
            from: fromUser.alias,
            from_ext: String(fromUser.number),
            subject: subject
        };

        if (!msgbase.save_msg(hdr, msgBody)) {
            sendJSON({ success: false, error: 'Failed to save message' }, '500 Internal Server Error');
            return;
        }

        // Update rate limit
        rateData.count++;
        var rateOut = new File(rateFile);
        if (rateOut.open('w')) {
            rateOut.write(JSON.stringify(rateData));
            rateOut.close();
        }

        sendJSON({ success: true });
    } finally {
        msgbase.close();
    }
}

function handleUnreadCount(body) {
    if (!body.user_id || typeof body.user_id !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: user_id' }, '400 Bad Request');
        return;
    }

    var msgbase = new MsgBase('mail');
    if (!msgbase.open()) {
        sendJSON({ success: true, unread_count: 0 });
        return;
    }

    try {
        var hdrs = msgbase.get_all_msg_headers(true);
        var count = 0;
        var userIdStr = String(body.user_id);

        for (var key in hdrs) {
            var hdr = hdrs[key];
            if (hdr.attr & MSG_DELETE) continue;
            if (hdr.attr & MSG_READ) continue;
            if (String(hdr.to_ext) !== userIdStr) continue;
            count++;
        }

        sendJSON({ success: true, unread_count: count });
    } finally {
        msgbase.close();
    }
}

function handleDelete(body) {
    if (!body.user_id || typeof body.user_id !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: user_id' }, '400 Bad Request');
        return;
    }
    if (!body.msg_number || typeof body.msg_number !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: msg_number' }, '400 Bad Request');
        return;
    }

    var msgbase = new MsgBase('mail');
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open mail base' }, '500 Internal Server Error');
        return;
    }

    try {
        // Verify message exists and belongs to this user
        var hdrs = msgbase.get_all_msg_headers(true);
        var hdr = hdrs ? hdrs[body.msg_number] : null;

        if (!hdr) {
            sendJSON({ success: false, error: 'Message not found' }, '404 Not Found');
            return;
        }

        if (String(hdr.to_ext) !== String(body.user_id)) {
            sendJSON({ success: false, error: 'Access denied' }, '403 Forbidden');
            return;
        }

        if (hdr.attr & MSG_DELETE) {
            sendJSON({ success: true });
            return;
        }

        // Get raw header (no expanded fields) for put_msg_header
        var rawHdr = msgbase.get_msg_header(false, hdr.number, false);
        if (!rawHdr) {
            sendJSON({ success: false, error: 'Failed to read message header' }, '500 Internal Server Error');
            return;
        }

        rawHdr.attr |= MSG_DELETE;
        if (!msgbase.put_msg_header(false, hdr.number, rawHdr)) {
            sendJSON({ success: false, error: 'Failed to delete message' }, '500 Internal Server Error');
            return;
        }

        sendJSON({ success: true });
    } finally {
        msgbase.close();
    }
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
