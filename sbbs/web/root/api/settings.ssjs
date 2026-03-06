// settings.ssjs — User settings endpoint
// POST /api/settings.ssjs
// Body: { "action": "...", ... }
// Header: X-API-Key: <key>

load('sbbsdefs.js');
var avatar_lib = load({}, 'avatar_lib.js');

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

    var action = body.action ? String(body.action) : '';
    var userId = parseInt(body.user_id, 10);
    if (!userId || userId < 1) {
        sendJSON({ success: false, error: 'Invalid user_id' }, '400 Bad Request');
        return;
    }

    var usr = new User(userId);
    if (!usr || !usr.number || (usr.settings & USER_DELETED)) {
        sendJSON({ success: false, error: 'User not found' }, '404 Not Found');
        return;
    }

    switch (action) {
        case 'get_settings':
            doGetSettings(usr);
            break;
        case 'update_profile':
            doUpdateProfile(usr, body);
            break;
        case 'change_password':
            doChangePassword(usr, body);
            break;
        case 'set_avatar':
            doSetAvatar(usr, body);
            break;
        default:
            sendJSON({ success: false, error: 'Unknown action' }, '400 Bad Request');
    }
}

function doGetSettings(usr) {
    var avatar = avatar_lib.read(usr.number, usr.alias);
    var avatarData = null;
    if (avatar_lib.is_enabled(avatar)) {
        avatarData = avatar.data;
    }

    sendJSON({
        success: true,
        location: usr.location || '',
        email: usr.netmail || '',
        avatar: avatarData
    });
}

function doUpdateProfile(usr, body) {
    var location = body.location !== undefined ? String(body.location).substr(0, 30) : usr.location;
    var email = body.email ? String(body.email).trim() : '';

    if (!email || email.indexOf('@') < 1 || email.indexOf('.') < 3) {
        sendJSON({ success: false, error: 'A valid email address is required' }, '400 Bad Request');
        return;
    }

    usr.location = location;

    var emailChanged = (email !== usr.netmail);
    if (emailChanged) {
        usr.netmail = email;
        usr.security.level = 50;

        var token = generateToken();
        var tokenDir = system.data_dir + 'verify_tokens/';
        var tokenFile = tokenDir + token + '.json';

        var f = new File(tokenFile);
        if (!f.open('w')) {
            sendJSON({ success: false, error: 'Failed to create verification token' }, '500 Internal Server Error');
            return;
        }
        f.write(JSON.stringify({
            user_id: usr.number,
            email: email,
            created: Math.floor(Date.now() / 1000)
        }));
        f.close();

        sendJSON({
            success: true,
            email_changed: true,
            verify_token: token,
            new_level: 50
        });
    } else {
        sendJSON({
            success: true,
            email_changed: false
        });
    }
}

function doChangePassword(usr, body) {
    var currentPassword = body.current_password ? String(body.current_password) : '';
    var newPassword = body.new_password ? String(body.new_password) : '';

    if (!currentPassword) {
        sendJSON({ success: false, error: 'Current password is required' }, '400 Bad Request');
        return;
    }
    if (newPassword.length < 4 || newPassword.length > 32) {
        sendJSON({ success: false, error: 'New password must be 4-32 characters' }, '400 Bad Request');
        return;
    }

    if (!login(usr.alias, currentPassword)) {
        sendJSON({ success: false, error: 'Current password is incorrect' }, '403 Forbidden');
        return;
    }

    usr.security.password = newPassword;
    sendJSON({ success: true });
}

function doSetAvatar(usr, body) {
    var collection = body.collection ? String(body.collection) : '';
    var offset = parseInt(body.offset, 10);

    if (!collection || !/^[\w.-]+\.bin$/i.test(collection)) {
        sendJSON({ success: false, error: 'Invalid collection filename' }, '400 Bad Request');
        return;
    }
    if (isNaN(offset) || offset < 0) {
        sendJSON({ success: false, error: 'Invalid offset' }, '400 Bad Request');
        return;
    }

    // Verify file exists
    var avatarPath = system.text_dir + 'avatars/' + collection;
    if (!file_exists(avatarPath)) {
        sendJSON({ success: false, error: 'Collection file not found' }, '404 Not Found');
        return;
    }

    var result = avatar_lib.import_file(usr.number, collection, offset);
    if (result === false) {
        sendJSON({ success: false, error: 'Failed to import avatar' }, '500 Internal Server Error');
        return;
    }

    sendJSON({ success: true });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
