// search.ssjs — Search messages across all sub-boards
// GET /api/search.ssjs?q=<query>&type=subject|all&limit=50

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

    var qParam = http_request.query.q;
    if (!qParam || !qParam[0]) {
        sendJSON({ success: false, error: 'Missing required parameter: q' }, '400 Bad Request');
        return;
    }
    var query = qParam[0];
    if (query.length < 2) {
        sendJSON({ success: false, error: 'Query must be at least 2 characters' }, '400 Bad Request');
        return;
    }

    var typeParam = http_request.query.type;
    var searchType = 'subject';
    if (typeParam && typeParam[0] === 'all') {
        searchType = 'all';
    }

    var limitParam = http_request.query.limit;
    var limit = 50;
    if (limitParam && limitParam[0]) {
        limit = parseInt(limitParam[0], 10);
        if (isNaN(limit) || limit < 1) limit = 50;
        if (limit > 100) limit = 100;
    }

    var queryLower = query.toLowerCase();
    var results = [];
    var total = 0;
    var hitLimit = false;

    for (var g = 0; g < msg_area.grp_list.length && !hitLimit; g++) {
        var grp = msg_area.grp_list[g];
        for (var s = 0; s < grp.sub_list.length && !hitLimit; s++) {
            var sub = grp.sub_list[s];

            var msgbase;
            try {
                msgbase = new MsgBase(sub.code);
                if (!msgbase.open()) continue;
            } catch (e) {
                continue;
            }

            try {
                var hdrs = msgbase.get_all_msg_headers(true);
                if (!hdrs) continue;

                for (var num in hdrs) {
                    var hdr = hdrs[num];

                    if (hdr.attr & MSG_DELETE) continue;

                    var subjectMatch = (hdr.subject || '').toLowerCase().indexOf(queryLower) !== -1;
                    var bodyMatch = false;

                    if (!subjectMatch && searchType === 'all') {
                        var body = msgbase.get_msg_body(false, hdr.number);
                        if (body && body.toLowerCase().indexOf(queryLower) !== -1) {
                            bodyMatch = true;
                        }
                    }

                    if (subjectMatch || bodyMatch) {
                        total++;
                        if (results.length < limit) {
                            results.push({
                                sub: sub.code,
                                sub_name: sub.name,
                                number: hdr.number,
                                thread_id: hdr.thread_id || hdr.number,
                                from: hdr.from,
                                subject: hdr.subject,
                                date: hdr.when_written_time
                            });
                        }
                        if (results.length >= limit) {
                            hitLimit = true;
                            break;
                        }
                    }
                }
            } finally {
                msgbase.close();
            }
        }
    }

    // Sort newest first
    results.sort(function(a, b) {
        return b.date - a.date;
    });

    sendJSON({
        success: true,
        results: results,
        total: total
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
