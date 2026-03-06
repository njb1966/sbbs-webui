// avatars.ssjs — Avatar collection listing endpoint
// GET /api/avatars.ssjs — list all collections
// GET /api/avatars.ssjs?collection=filename.bin — get avatars in a collection

load('sbbsdefs.js');
var avatar_lib = load({}, 'avatar_lib.js');
var sauce_lib = load({}, 'sauce_lib.js');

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

    var avatarDir = system.text_dir + 'avatars/';
    var collection = http_request.query.collection;

    if (collection && collection[0]) {
        getCollectionAvatars(avatarDir, collection[0]);
    } else {
        listCollections(avatarDir);
    }
}

function listCollections(avatarDir) {
    var files = directory(avatarDir + '*.bin');
    var collections = [];

    for (var i = 0; i < files.length; i++) {
        var filename = file_getname(files[i]);
        var sauce = sauce_lib.read(files[i]);
        var count = 0;
        if (sauce && sauce.filesize > 0) {
            count = Math.floor(sauce.filesize / avatar_lib.size);
        }
        if (count < 1) {
            continue;
        }

        // Derive display name from filename: strip extension, replace dots/underscores
        var name = filename.replace(/\.bin$/i, '').replace(/[._]/g, ' ');

        collections.push({
            filename: filename,
            name: name,
            count: count
        });
    }

    sendJSON({ success: true, collections: collections });
}

function getCollectionAvatars(avatarDir, collection) {
    collection = String(collection);

    if (!/^[\w.-]+\.bin$/i.test(collection)) {
        sendJSON({ success: false, error: 'Invalid collection filename' }, '400 Bad Request');
        return;
    }

    var filepath = avatarDir + collection;
    if (!file_exists(filepath)) {
        sendJSON({ success: false, error: 'Collection not found' }, '404 Not Found');
        return;
    }

    var sauce = sauce_lib.read(filepath);
    var count = 0;
    if (sauce && sauce.filesize > 0) {
        count = Math.floor(sauce.filesize / avatar_lib.size);
    }
    if (count < 1) {
        sendJSON({ success: false, error: 'No avatars in collection' }, '400 Bad Request');
        return;
    }

    var avatars = [];
    for (var i = 0; i < count; i++) {
        var data = avatar_lib.import_file(null, collection, i);
        if (data) {
            avatars.push({ offset: i, data: data });
        }
    }

    sendJSON({
        success: true,
        filename: collection,
        avatars: avatars
    });
}

try {
    main();
} catch (err) {
    sendJSON({ success: false, error: 'Internal error: ' + String(err) }, '500 Internal Server Error');
}
