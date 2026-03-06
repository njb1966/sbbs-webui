// areas.ssjs — Message area listing
// GET /api/areas.ssjs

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

    // Optional: filter subs by user access level
    var usr = null;
    var userId = http_request.query.user_id;
    if (userId && userId[0]) {
        var num = parseInt(userId[0], 10);
        if (num > 0) {
            usr = new User(num);
            if (usr.settings & USER_DELETED) {
                usr = null;
            }
        }
    }

    var groups = [];

    for (var g = 0; g < msg_area.grp_list.length; g++) {
        var grp = msg_area.grp_list[g];
        var subs = [];

        for (var s = 0; s < grp.sub_list.length; s++) {
            var sub = grp.sub_list[s];

            // If a user context is provided, skip subs they cannot access
            if (usr && sub.ars && !usr.compare_ars(sub.ars)) {
                continue;
            }

            // Get post count and last post info
            var total_msgs = 0;
            var last_post = null;

            try {
                var msgbase = new MsgBase(sub.code);
                if (msgbase.open()) {
                    total_msgs = msgbase.total_msgs;

                    // Scan backwards from the end to find the last non-deleted message
                    var hdrs = msgbase.get_all_msg_headers(true);
                    if (hdrs) {
                        var lastNum = 0;
                        var count = 0;
                        for (var num in hdrs) {
                            var h = hdrs[num];
                            if (h.attr & MSG_DELETE) continue;
                            count++;
                            if (h.number > lastNum) {
                                lastNum = h.number;
                                last_post = {
                                    from: h.from,
                                    date: h.when_written_time
                                };
                            }
                        }
                        total_msgs = count;
                    }

                    msgbase.close();
                }
            } catch (e) {
                // Non-fatal: sub still listed, just without stats
            }

            subs.push({
                index: sub.index,
                name: sub.name,
                code: sub.code,
                description: sub.description,
                can_read: sub.can_read,
                can_post: sub.can_post,
                total_msgs: total_msgs,
                last_post: last_post
            });
        }

        // Only include groups that have visible subs
        if (subs.length > 0) {
            groups.push({
                index: grp.index,
                name: grp.name,
                description: grp.description,
                sub_boards: subs
            });
        }
    }

    sendJSON({
        success: true,
        groups: groups
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
