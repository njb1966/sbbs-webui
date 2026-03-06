// thread_msgs.ssjs — Full thread message retrieval
// GET /api/thread_msgs.ssjs?sub=<sub_code>&thread_id=<N>

load('sbbsdefs.js');
var avatar_lib = load({}, 'avatar_lib.js');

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

    // Parse query parameters
    var sub = http_request.query.sub;
    if (!sub || !sub[0]) {
        sendJSON({ success: false, error: 'Missing required parameter: sub' }, '400 Bad Request');
        return;
    }
    sub = sub[0];

    var threadIdParam = http_request.query.thread_id;
    if (!threadIdParam || !threadIdParam[0]) {
        sendJSON({ success: false, error: 'Missing required parameter: thread_id' }, '400 Bad Request');
        return;
    }
    var threadId = parseInt(threadIdParam[0], 10);
    if (isNaN(threadId)) {
        sendJSON({ success: false, error: 'Invalid thread_id' }, '400 Bad Request');
        return;
    }

    // Pagination parameters
    var offset = 0;
    var limit = 25;
    if (http_request.query.offset && http_request.query.offset[0]) {
        offset = parseInt(http_request.query.offset[0], 10);
        if (isNaN(offset) || offset < 0) offset = 0;
    }
    if (http_request.query.limit && http_request.query.limit[0]) {
        limit = parseInt(http_request.query.limit[0], 10);
        if (isNaN(limit) || limit < 1) limit = 25;
        if (limit > 100) limit = 100;
    }

    // Open message base
    var msgbase = new MsgBase(sub);
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open message base: ' + sub }, '404 Not Found');
        return;
    }

    try {
        var hdrs = msgbase.get_all_msg_headers(true);
        if (!hdrs) {
            sendJSON({ success: true, messages: [] });
            return;
        }

        // Find the root message to get subject for fallback matching
        var rootHdr = hdrs[threadId];
        var rootSubject = null;
        if (rootHdr) {
            rootSubject = (rootHdr.subject || '').replace(/^(re:\s*)+/i, '').toLowerCase().trim();
        }

        var messages = [];
        var avatarCache = {};

        for (var num in hdrs) {
            var hdr = hdrs[num];

            // Skip deleted messages
            if (hdr.attr & MSG_DELETE) {
                continue;
            }

            var match = false;

            // Match by thread_id
            if (hdr.thread_id && hdr.thread_id === threadId) {
                match = true;
            }
            // Match the root message itself
            else if (hdr.number === threadId) {
                match = true;
            }
            // Fallback: match by normalized subject if no thread_id
            else if (rootSubject && (!hdr.thread_id || hdr.thread_id === 0)) {
                var normalizedSubj = (hdr.subject || '').replace(/^(re:\s*)+/i, '').toLowerCase().trim();
                if (normalizedSubj === rootSubject) {
                    match = true;
                }
            }

            if (match) {
                var body = msgbase.get_msg_body(false, hdr.number);

                // Look up avatar (cached per username)
                var avatarData = null;
                var authorName = hdr.from || '';
                if (authorName in avatarCache) {
                    avatarData = avatarCache[authorName];
                } else {
                    var userNum = system.matchuser(authorName);
                    if (userNum > 0) {
                        var avatar = avatar_lib.read(userNum, authorName);
                        if (avatar_lib.is_enabled(avatar)) {
                            avatarData = avatar.data;
                        }
                    }
                    avatarCache[authorName] = avatarData;
                }

                messages.push({
                    number: hdr.number,
                    from: hdr.from,
                    to: hdr.to,
                    subject: hdr.subject,
                    date: hdr.when_written_time,
                    thread_id: hdr.thread_id || null,
                    body: sanitizeForJSON(body),
                    avatar: avatarData
                });
            }
        }

        // Sort by message number (chronological order)
        messages.sort(function(a, b) {
            return a.number - b.number;
        });

        var total = messages.length;
        messages = messages.slice(offset, offset + limit);

        sendJSON({
            success: true,
            sub: sub,
            thread_id: threadId,
            total: total,
            offset: offset,
            limit: limit,
            messages: messages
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
