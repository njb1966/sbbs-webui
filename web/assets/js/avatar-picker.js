/**
 * Avatar Picker — lazy-loading collection browser
 * Requires AvatarRenderer (avatar.js) to be loaded first.
 */
(function () {
    'use strict';

    var toggleBtn = document.getElementById('toggle-picker');
    var pickerEl  = document.getElementById('avatar-picker');
    var collectionsEl = document.getElementById('avatar-collections');
    var avatarForm = document.getElementById('avatar-form');
    var collectionInput = document.getElementById('avatar_collection');
    var offsetInput = document.getElementById('avatar_offset');
    var previewEl = document.getElementById('selected-avatar-preview');

    if (!toggleBtn || !pickerEl) return;

    var collectionsLoaded = false;
    var loadedCollections = {};
    var selectedItem = null;

    toggleBtn.addEventListener('click', function () {
        var visible = pickerEl.style.display !== 'none';
        pickerEl.style.display = visible ? 'none' : 'block';

        if (!visible && !collectionsLoaded) {
            loadCollections();
        }
    });

    function loadCollections() {
        collectionsLoaded = true;
        collectionsEl.innerHTML = '<p class="form-note">Loading collections...</p>';

        fetch('/api/avatars')
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (!data.success || !data.collections) {
                    collectionsEl.innerHTML = '<p class="error-msg">Failed to load avatar collections.</p>';
                    return;
                }
                collectionsEl.innerHTML = '';
                data.collections.forEach(function (col) {
                    var section = document.createElement('div');
                    section.className = 'avatar-collection';

                    var header = document.createElement('div');
                    header.className = 'avatar-collection-name';
                    header.textContent = col.name + ' (' + col.count + ')';
                    header.dataset.filename = col.filename;

                    var grid = document.createElement('div');
                    grid.className = 'avatar-grid';
                    grid.style.display = 'none';
                    grid.id = 'grid-' + col.filename;

                    header.addEventListener('click', function () {
                        var isOpen = grid.style.display !== 'none';
                        grid.style.display = isOpen ? 'none' : 'flex';
                        header.classList.toggle('expanded', !isOpen);

                        if (!isOpen && !loadedCollections[col.filename]) {
                            loadCollection(col.filename, grid);
                        }
                    });

                    section.appendChild(header);
                    section.appendChild(grid);
                    collectionsEl.appendChild(section);
                });
            })
            .catch(function () {
                collectionsEl.innerHTML = '<p class="error-msg">Failed to load avatar collections.</p>';
            });
    }

    function loadCollection(filename, grid) {
        loadedCollections[filename] = true;
        grid.innerHTML = '<p class="form-note">Loading avatars...</p>';

        fetch('/api/avatars?collection=' + encodeURIComponent(filename))
            .then(function (res) { return res.json(); })
            .then(function (data) {
                grid.innerHTML = '';
                if (!data.success || !data.avatars) {
                    grid.innerHTML = '<p class="error-msg">Failed to load avatars.</p>';
                    return;
                }
                data.avatars.forEach(function (avatar) {
                    var item = document.createElement('div');
                    item.className = 'avatar-grid-item';
                    item.dataset.collection = filename;
                    item.dataset.offset = avatar.offset;
                    item.dataset.avatar = avatar.data;

                    AvatarRenderer.render(avatar.data, item);

                    item.addEventListener('click', function () {
                        selectAvatar(item, filename, avatar.offset, avatar.data);
                    });

                    grid.appendChild(item);
                });
            })
            .catch(function () {
                grid.innerHTML = '<p class="error-msg">Failed to load avatars.</p>';
            });
    }

    function selectAvatar(item, collection, offset, base64) {
        // Remove previous selection
        if (selectedItem) {
            selectedItem.classList.remove('selected');
        }
        selectedItem = item;
        item.classList.add('selected');

        // Populate hidden form
        collectionInput.value = collection;
        offsetInput.value = offset;
        avatarForm.style.display = 'block';

        // Render preview
        AvatarRenderer.render(base64, previewEl);
    }
})();
