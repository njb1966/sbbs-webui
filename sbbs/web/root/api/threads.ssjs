// threads.ssjs — Thread listing with pagination
// GET /api/threads.ssjs?sub=<sub_code>&offset=0&limit=25

load('sbbsdefs.js');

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
            sendJSON({ success: true, threads: [], total: 0, offset: offset, limit: limit });
            return;
        }

        // Group messages by thread_id, fall back to thread_back chain or subject
        var threads = {};

        for (var num in hdrs) {
            var hdr = hdrs[num];

            // Skip deleted messages
            if (hdr.attr & MSG_DELETE) {
                continue;
            }

            // Determine thread key: prefer thread_id, fall back to normalized subject
            var threadKey;
            if (hdr.thread_id && hdr.thread_id > 0) {
                threadKey = 't_' + hdr.thread_id;
            } else {
                // Normalize subject: strip Re: prefixes
                var subj = hdr.subject || '(no subject)';
                subj = subj.replace(/^(re:\s*)+/i, '').toLowerCase().trim();
                threadKey = 's_' + subj;
            }

            if (!threads[threadKey]) {
                threads[threadKey] = {
                    thread_id: hdr.thread_id || hdr.number,
                    subject: hdr.subject || '(no subject)',
                    from: hdr.from,
                    date: hdr.when_written_time,
                    last_date: hdr.when_written_time,
                    reply_count: 0,
                    first_msg_num: hdr.number
                };
            } else {
                threads[threadKey].reply_count++;
                if (hdr.when_written_time > threads[threadKey].last_date) {
                    threads[threadKey].last_date = hdr.when_written_time;
                }
            }
        }

        // Convert to array and sort by last activity (newest first)
        var threadList = [];
        for (var key in threads) {
            threadList.push(threads[key]);
        }
        threadList.sort(function(a, b) {
            return b.last_date - a.last_date;
        });

        var total = threadList.length;

        // Apply pagination
        var paginated = threadList.slice(offset, offset + limit);

        sendJSON({
            success: true,
            sub: sub,
            threads: paginated,
            total: total,
            offset: offset,
            limit: limit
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
