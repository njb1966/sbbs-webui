// post.ssjs — New message posting
// POST /api/post.ssjs
// Body: { "sub": "...", "from_user_id": N, "to": "All", "subject": "...", "body": "...", "reply_id": null }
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

function sanitizeUnicode(str) {
    var replacements = [
        [/\u2018|\u2019|\u201A|\u2032/g, "'"],
        [/\u201C|\u201D|\u201E|\u2033/g, '"'],
        [/\u2014/g, '--'],
        [/\u2013/g, '-'],
        [/\u2026/g, '...'],
        [/\u00A0/g, ' '],
        [/\u00AB|\u00BB/g, '"'],
        [/\u02C6/g, '^'],
        [/\u2039/g, '<'],
        [/\u203A/g, '>'],
        [/\u00B7|\u2022/g, '*'],
        [/\u2122/g, '(TM)'],
        [/\u00A9/g, '(c)'],
        [/\u00AE/g, '(R)']
    ];
    for (var i = 0; i < replacements.length; i++) {
        str = str.replace(replacements[i][0], replacements[i][1]);
    }
    return str;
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

    // Validate required fields
    if (!body.sub) {
        sendJSON({ success: false, error: 'Missing required field: sub' }, '400 Bad Request');
        return;
    }
    if (!body.from_user_id || typeof body.from_user_id !== 'number') {
        sendJSON({ success: false, error: 'Missing or invalid field: from_user_id' }, '400 Bad Request');
        return;
    }
    if (!body.subject || !body.subject.trim()) {
        sendJSON({ success: false, error: 'Missing required field: subject' }, '400 Bad Request');
        return;
    }
    if (!body.body || !body.body.trim()) {
        sendJSON({ success: false, error: 'Missing required field: body' }, '400 Bad Request');
        return;
    }

    var to = body.to || 'All';

    // Validate user exists and is not deleted
    var usr = new User(body.from_user_id);
    if (!usr || !usr.number) {
        sendJSON({ success: false, error: 'User not found' }, '404 Not Found');
        return;
    }
    if (usr.settings & USER_DELETED) {
        sendJSON({ success: false, error: 'User account is deleted' }, '403 Forbidden');
        return;
    }

    // Reject unvalidated users (level < 60)
    if (usr.security.level < 60) {
        sendJSON({ success: false, error: 'Account not yet validated' }, '403 Forbidden');
        return;
    }

    // Open message base
    var msgbase = new MsgBase(body.sub);
    if (!msgbase.open()) {
        sendJSON({ success: false, error: 'Failed to open message base: ' + body.sub }, '404 Not Found');
        return;
    }

    try {
        // Build message header
        var hdr = {
            to: to,
            from: usr.alias,
            from_ext: String(usr.number),
            subject: body.subject.trim()
        };

        // Handle reply threading
        if (body.reply_id) {
            var replyId = parseInt(body.reply_id, 10);
            if (!isNaN(replyId)) {
                var replyHdr = msgbase.get_msg_header(false, replyId);
                if (replyHdr) {
                    hdr.thread_back = replyId;
                    // Inherit thread_id from parent, or use parent's number as thread root
                    hdr.thread_id = replyHdr.thread_id || replyId;
                }
            }
        }

        // Sanitize UTF-8 characters that Synchronet can't store
        var msgText = sanitizeUnicode(body.body.trim());

        // Save message
        if (!msgbase.save_msg(hdr, msgText)) {
            sendJSON({ success: false, error: 'Failed to save message' }, '500 Internal Server Error');
            return;
        }

        // Send reply notifications to other thread participants
        if (hdr.thread_id) {
            try {
                sendReplyNotifications(body.sub, hdr.thread_id, usr.alias, usr.number, body.subject.trim());
            } catch (notifyErr) {
                // Notifications must never break posting — silently continue
            }
        }

        sendJSON({
            success: true,
            message_number: hdr.number
        });
    } finally {
        msgbase.close();
    }
}

function sendReplyNotifications(sub, threadId, posterAlias, posterUserId, threadSubject) {
    var msgbase = new MsgBase(sub);
    if (!msgbase.open()) return;

    try {
        var hdrs = msgbase.get_all_msg_headers(true);
        if (!hdrs) return;

        // Collect unique participant aliases, excluding the poster
        var participants = {};
        for (var num in hdrs) {
            var h = hdrs[num];
            if (h.attr & MSG_DELETE) continue;

            var match = false;
            if (h.number === threadId) match = true;
            else if (h.thread_id && h.thread_id === threadId) match = true;

            if (match && h.from && h.from !== posterAlias) {
                participants[h.from] = true;
            }
        }

        var aliases = Object.keys(participants);
        if (aliases.length === 0) return;

        // Normalize subject: strip leading Re: prefixes
        var normalizedSubject = 'Re: ' + threadSubject.replace(/^(Re:\s*)+/i, '').trim();

        var mailbase = new MsgBase('mail');
        if (!mailbase.open()) return;

        try {
            for (var i = 0; i < aliases.length; i++) {
                var toAlias = aliases[i];
                var toUserNum = system.matchuser(toAlias);
                if (toUserNum < 1) continue; // deleted or unknown user

                try {
                    var mailHdr = {
                        to: toAlias,
                        to_ext: String(toUserNum),
                        from: posterAlias,
                        from_ext: String(posterUserId),
                        subject: normalizedSubject
                    };
                    var mailBody = posterAlias + ' replied to "' + normalizedSubject.replace(/^Re:\s*/i, '') + '" in ' + sub + '.';
                    mailbase.save_msg(mailHdr, mailBody);
                } catch (innerErr) {
                    // Skip this participant, continue with others
                }
            }
        } finally {
            mailbase.close();
        }
    } finally {
        msgbase.close();
    }
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
