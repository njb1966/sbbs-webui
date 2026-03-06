// profile.ssjs — Public user profile endpoint
// GET /api/profile.ssjs?handle=X

load('sbbsdefs.js');
var avatar_lib = load({}, 'avatar_lib.js');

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

    var handle = http_request.query.handle;
    if (!handle || !handle[0]) {
        sendJSON({ success: false, error: 'Missing handle parameter' }, '400 Bad Request');
        return;
    }
    handle = handle[0];

    // Look up user
    var userNum = system.matchuser(handle);
    if (userNum === 0) {
        sendJSON({ success: false, error: 'User not found' }, '404 Not Found');
        return;
    }

    var usr = new User(userNum);

    // Check user is not deleted
    if (usr.settings & USER_DELETED) {
        sendJSON({ success: false, error: 'User not found' }, '404 Not Found');
        return;
    }

    // Read avatar (falls back to auto-identicon if none set)
    var avatar = avatar_lib.read(usr.number, usr.alias);
    var avatarData = null;
    if (avatar_lib.is_enabled(avatar)) {
        avatarData = avatar.data; // base64-encoded 120-byte binary
    }

    sendJSON({
        success: true,
        profile: {
            user_id:      usr.number,
            handle:       usr.alias,
            location:     usr.location || '',
            level:        usr.security.level,
            firston:      usr.stats.firston_date,
            laston:       usr.stats.laston_date,
            total_logons: usr.stats.total_logons,
            total_posts:  usr.stats.total_posts,
            total_timeon: usr.stats.total_timeon,
            avatar:       avatarData
        }
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
