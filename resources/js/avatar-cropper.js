import axios from 'axios';

const CIRCLE_SIZE = 220;
const OUTPUT_SIZE = 480;
const MIN_ZOOM = 1;
const MAX_ZOOM = 3;

function setupAvatarCropper(root) {
    const uploadUrl = root.dataset.uploadUrl;
    const dropzone = root.querySelector('[data-dropzone]');
    const fileInput = root.querySelector('[data-file-input]');
    const editor = root.querySelector('[data-editor]');
    const circle = root.querySelector('[data-circle]');
    const image = root.querySelector('[data-cropper-image]');
    const zoomRange = root.querySelector('[data-zoom-range]');
    const saveButton = root.querySelector('[data-save-avatar]');
    const cancelButton = root.querySelector('[data-cancel-avatar]');
    const errorBox = root.querySelector('[data-avatar-error]');
    const previewImg = root.querySelector('[data-avatar-preview]');
    const placeholder = root.querySelector('[data-avatar-placeholder]');
    const saveIllustratedButton = root.querySelector('[data-save-illustrated]');
    const cancelIllustratedButton = root.querySelector('[data-cancel-illustrated]');

    // Az illusztrált avatar kiválasztott, de még nem mentett kulcsa (null: nincs függő választás).
    let pendingIllustratedKey = null;

    let naturalWidth = 0;
    let naturalHeight = 0;
    let baseScale = 1;
    let zoom = MIN_ZOOM;
    let translateX = 0;
    let translateY = 0;
    let dragging = false;
    let dragStartX = 0;
    let dragStartY = 0;
    let dragOriginX = 0;
    let dragOriginY = 0;

    function showError(message) {
        errorBox.textContent = message;
        errorBox.classList.remove('d-none');
    }

    /**
     * 429 esetén "túl sok próbálkozás, próbáld újra X múlva" üzenet a szerver Retry-After fejlécéből
     * (App\Http\Middleware\LightThrottle); az időtartamot a böngésző formázza a nyelvnek megfelelően.
     * Null, ha nem 429-es a hiba, vagy nincs használható fejléc.
     */
    function throttleMessage(error) {
        if (error?.response?.status !== 429 || !root.dataset.errorThrottled) {
            return null;
        }

        const seconds = Number(error.response.headers?.['retry-after']);
        if (!Number.isFinite(seconds) || seconds <= 0) {
            return null;
        }

        const [value, unit] = seconds >= 60 ? [Math.ceil(seconds / 60), 'minute'] : [Math.ceil(seconds), 'second'];
        let time = `${value} ${unit}`;

        try {
            time = new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'unit', unit, unitDisplay: 'long' }).format(value);
        } catch {
            // Régi böngésző: a nyers érték marad.
        }

        return root.dataset.errorThrottled.replace(':time', time);
    }

    /**
     * Sikeres mentés visszajelzése: a gomb rövid időre zöld lesz, és "Mentve" feliratot kap (✓ jellel), utána
     * visszaáll. A feliratot a data-saved-label adja (lásd avatar-manager.blade.php).
     */
    function flashSaved(button) {
        const label = root.dataset.savedLabel;
        if (!button || !label) {
            return;
        }

        const original = { text: button.textContent, classes: button.className };
        button.textContent = `✓ ${label}`;
        button.classList.remove('btn-primary');
        button.classList.add('btn-saved');

        setTimeout(() => {
            button.textContent = original.text;
            button.className = original.classes;
        }, 1800);
    }

    function clearError() {
        errorBox.classList.add('d-none');
        errorBox.textContent = '';
    }

    function currentScale() {
        return baseScale * zoom;
    }

    function clampTranslation() {
        const scale = currentScale();
        const maxOffsetX = Math.max(0, (naturalWidth * scale - CIRCLE_SIZE) / 2);
        const maxOffsetY = Math.max(0, (naturalHeight * scale - CIRCLE_SIZE) / 2);

        translateX = Math.min(maxOffsetX, Math.max(-maxOffsetX, translateX));
        translateY = Math.min(maxOffsetY, Math.max(-maxOffsetY, translateY));
    }

    function applyTransform() {
        const scale = currentScale();
        const offsetX = CIRCLE_SIZE / 2 - (naturalWidth * scale) / 2 + translateX;
        const offsetY = CIRCLE_SIZE / 2 - (naturalHeight * scale) / 2 + translateY;

        image.style.transform = `translate(${offsetX}px, ${offsetY}px) scale(${scale})`;
    }

    function resetEditorState() {
        zoom = MIN_ZOOM;
        translateX = 0;
        translateY = 0;
        zoomRange.value = String(MIN_ZOOM);
    }

    function loadFile(file) {
        clearError();
        cancelIllustratedSelection();

        if (!file || !file.type.startsWith('image/')) {
            showError(root.dataset.errorInvalidType || 'Invalid file.');
            return;
        }

        const reader = new FileReader();

        reader.onload = () => {
            image.onload = () => {
                naturalWidth = image.naturalWidth;
                naturalHeight = image.naturalHeight;
                baseScale = Math.max(CIRCLE_SIZE / naturalWidth, CIRCLE_SIZE / naturalHeight);

                image.style.width = `${naturalWidth}px`;
                image.style.height = `${naturalHeight}px`;

                resetEditorState();
                applyTransform();

                dropzone.classList.add('d-none');
                editor.classList.remove('d-none');
            };
            image.src = reader.result;
        };

        reader.readAsDataURL(file);
    }

    function onDragStart(event) {
        dragging = true;
        circle.setPointerCapture(event.pointerId);
        dragStartX = event.clientX;
        dragStartY = event.clientY;
        dragOriginX = translateX;
        dragOriginY = translateY;
    }

    function onDragMove(event) {
        if (!dragging) {
            return;
        }

        translateX = dragOriginX + (event.clientX - dragStartX);
        translateY = dragOriginY + (event.clientY - dragStartY);
        clampTranslation();
        applyTransform();
    }

    function onDragEnd(event) {
        dragging = false;
        if (circle.hasPointerCapture(event.pointerId)) {
            circle.releasePointerCapture(event.pointerId);
        }
    }

    function onZoomInput() {
        zoom = parseFloat(zoomRange.value);
        clampTranslation();
        applyTransform();
    }

    function renderOutputBlob() {
        return new Promise((resolve, reject) => {
            const canvas = document.createElement('canvas');
            canvas.width = OUTPUT_SIZE;
            canvas.height = OUTPUT_SIZE;

            const ctx = canvas.getContext('2d');
            const canvasScale = OUTPUT_SIZE / CIRCLE_SIZE;
            const scale = currentScale();
            const offsetX = CIRCLE_SIZE / 2 - (naturalWidth * scale) / 2 + translateX;
            const offsetY = CIRCLE_SIZE / 2 - (naturalHeight * scale) / 2 + translateY;

            ctx.save();
            ctx.scale(canvasScale, canvasScale);
            ctx.translate(offsetX, offsetY);
            ctx.scale(scale, scale);
            ctx.drawImage(image, 0, 0);
            ctx.restore();

            canvas.toBlob((blob) => {
                if (blob) {
                    resolve(blob);
                } else {
                    reject(new Error('canvas.toBlob failed'));
                }
            }, 'image/jpeg', 0.92);
        });
    }

    /**
     * A tárolt avatar_path (lásd AvatarService::storeUpload()/
     * selectIllustrated()) mindig UGYANAZT a fájlnevet írja felül
     * (avatars/{user_id}.{ext}) - két illusztrált avatar közötti váltásnál
     * (pl. male-1 -> male-3) az avatarUrl() emiatt SZÓ SZERINT ugyanazt a
     * URL-t adja vissza. Egy <img>.src-nek ugyanarra a string-re állítása
     * nem vált ki új letöltést/rerendert a böngészőben - ezért kell egy
     * cache-busting query paraméter minden frissítéskor.
     */
    function withCacheBuster(url) {
        const separator = url.includes('?') ? '&' : '?';
        return `${url}${separator}v=${Date.now()}`;
    }

    function applyAvatarUrl(url) {
        const bustedUrl = withCacheBuster(url);
        root.querySelector('[data-remove-avatar]')?.classList.remove('d-none');
        // A kötelező profilképet kérő onboarding-oldal "Tovább" linkje a kép
        // elmentéséig inaktív (onboarding/avatar.blade.php).
        document.querySelectorAll('[data-enable-on-avatar]').forEach((el) => {
            el.classList.remove('disabled');
            el.removeAttribute('aria-disabled');
            el.removeAttribute('tabindex');
        });
        const currentPreview = root.querySelector('[data-avatar-preview]');

        if (currentPreview) {
            currentPreview.src = bustedUrl;
        } else if (placeholder) {
            const img = document.createElement('img');
            img.src = bustedUrl;
            img.alt = '';
            img.className = placeholder.parentElement.querySelector('.avatar-cropper-avatar-img')?.className
                || 'avatar-cropper-avatar-img';
            img.setAttribute('data-avatar-preview', '');
            placeholder.replaceWith(img);
        }

        // A navbar user-dropdownjának saját, kis avatarja (lásd
        // resources/views/components/nav-avatar.blade.php) a #avatar-cropper
        // gyökértől teljesen független DOM-ágon él - itt frissítjük, hogy a
        // /account vagy /profile oldalon végzett váltás ne csak
        // oldalújratöltés után látszódjon a navbaron is.
        const navAvatar = document.querySelector('[data-nav-avatar]');
        if (navAvatar) {
            if (navAvatar.tagName === 'IMG') {
                navAvatar.src = bustedUrl;
            } else {
                const img = document.createElement('img');
                img.src = bustedUrl;
                img.alt = '';
                img.className = 'nav-avatar';
                img.setAttribute('data-nav-avatar', '');
                navAvatar.replaceWith(img);
            }
        }
    }

    async function onSave() {
        clearError();
        saveButton.disabled = true;

        try {
            const blob = await renderOutputBlob();
            const formData = new FormData();
            formData.append('avatar', blob, 'avatar.jpg');

            const { data } = await axios.post(uploadUrl, formData);
            applyAvatarUrl(data.avatarUrl);
            flashSaved(saveButton);

            editor.classList.add('d-none');
            dropzone.classList.remove('d-none');
            fileInput.value = '';
        } catch (error) {
            const message = throttleMessage(error)
                || error?.response?.data?.errors?.avatar?.[0]
                || root.dataset.errorUpload
                || 'Upload failed.';
            showError(message);
        } finally {
            saveButton.disabled = false;
        }
    }

    // A mentés előtti élő előnézet visszaállításához: a korábbi kép src-je, vagy (kép nélküli profilnál) jelzés, hogy
    // a kezdőbetűs helyettesítő helyén ideiglenes <img> van.
    let previewBackup = null;

    /**
     * A profilkép előnézete azonnal a kiválasztott avatarra vált (mentés nélkül). Ha a profilnak nincs képe, a
     * kezdőbetűs helyettesítő rejtve marad, és egy ideiglenes <img> mutatja a választást.
     */
    function previewIllustrated(src) {
        const currentPreview = root.querySelector('[data-avatar-preview]');

        if (currentPreview) {
            if (previewBackup === null) {
                previewBackup = { src: currentPreview.getAttribute('src') };
            }
            currentPreview.src = src;

            return;
        }

        const holder = root.querySelector('[data-avatar-placeholder]');
        if (!holder) {
            return;
        }

        const img = document.createElement('img');
        img.src = src;
        img.alt = '';
        img.className = 'avatar-cropper-avatar-img';
        img.setAttribute('data-avatar-preview', '');
        img.setAttribute('data-avatar-preview-temp', '');
        holder.classList.add('d-none');
        holder.after(img);
        previewBackup = { temp: true };
    }

    function restorePreview() {
        if (previewBackup === null) {
            return;
        }

        const currentPreview = root.querySelector('[data-avatar-preview]');

        if (previewBackup.temp) {
            currentPreview?.remove();
            root.querySelector('[data-avatar-placeholder]')?.classList.remove('d-none');
        } else if (currentPreview) {
            currentPreview.src = previewBackup.src;
        }

        previewBackup = null;
    }

    /** Sikeres mentés után az ideiglenes előnézet véglegessé válik (a kezdőbetűs helyettesítő megszűnik). */
    function commitPreview() {
        if (previewBackup?.temp) {
            root.querySelector('[data-avatar-preview-temp]')?.removeAttribute('data-avatar-preview-temp');
            root.querySelector('[data-avatar-placeholder]')?.remove();
        }

        previewBackup = null;
    }

    /**
     * Az illusztrált avatar kiválasztása csak jelölés: a Mentés gomb aktiválódik, a kérés (és az avatar
     * cseréje) csak annak megnyomására megy el. Egy nyitott vágó-szerkesztő bezárul, mert egyszerre egy
     * függő módosítás lehet.
     */
    function onSelectIllustrated(thumb) {
        clearError();
        onCancel();

        pendingIllustratedKey = thumb.dataset.key;
        previewIllustrated(thumb.getAttribute('src'));

        root.querySelectorAll('[data-illustrated-avatar]').forEach((el) => {
            const selected = el === thumb;
            el.classList.toggle('avatar-illustrated-thumb--selected', selected);
            el.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });

        saveIllustratedButton.disabled = false;
        cancelIllustratedButton.disabled = false;
    }

    function clearIllustratedSelection() {
        pendingIllustratedKey = null;

        root.querySelectorAll('[data-illustrated-avatar]').forEach((el) => {
            el.classList.remove('avatar-illustrated-thumb--selected');
            el.setAttribute('aria-pressed', 'false');
        });

        if (saveIllustratedButton) {
            saveIllustratedButton.disabled = true;
            cancelIllustratedButton.disabled = true;
        }
    }

    /** A függő választás elvetése: az előnézet visszaáll a mentett képre. */
    function cancelIllustratedSelection() {
        restorePreview();
        clearIllustratedSelection();
    }

    async function onSaveIllustrated() {
        const illustratedUrl = root.dataset.illustratedUrl;
        if (!illustratedUrl || pendingIllustratedKey === null) {
            return;
        }

        clearError();
        saveIllustratedButton.disabled = true;

        try {
            const { data } = await axios.post(illustratedUrl, { key: pendingIllustratedKey });
            applyAvatarUrl(data.avatarUrl);
            commitPreview();
            clearIllustratedSelection();
            flashSaved(saveIllustratedButton);
        } catch (error) {
            showError(throttleMessage(error) || root.dataset.errorUpload || 'Upload failed.');
            // A választás megmarad: a mentés újrapróbálható.
            saveIllustratedButton.disabled = false;
        }
    }

    function setupIllustratedPicker() {
        const sets = root.querySelectorAll('[data-illustrated-set]');
        const tabs = root.querySelectorAll('[data-illustrated-tab]');
        const thumbs = root.querySelectorAll('[data-illustrated-avatar]');

        if (!sets.length) {
            return;
        }

        function showSet(setName) {
            sets.forEach((el) => {
                el.classList.toggle('d-none', el.dataset.illustratedSet !== setName);
            });
            tabs.forEach((tab) => {
                const isActive = tab.dataset.illustratedTab === setName;
                tab.classList.toggle('active', isActive);
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
        }

        thumbs.forEach((thumb) => {
            const activate = () => onSelectIllustrated(thumb);
            thumb.addEventListener('click', activate);
            thumb.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    activate();
                }
            });
        });

        tabs.forEach((tab) => {
            tab.addEventListener('click', () => showSet(tab.dataset.illustratedTab));
        });

        saveIllustratedButton?.addEventListener('click', onSaveIllustrated);
        cancelIllustratedButton?.addEventListener('click', cancelIllustratedSelection);

        // A nem-radiogombok (ha a lapon vannak, pl. /profile) a saját
        // kártyájukban élnek, nem ez alatt a #avatar-cropper gyökér alatt -
        // ezért a teljes dokumentumban keressük őket, defenzíven (pl. az
        // /account oldalon egyáltalán nincs nem-választó).
        document.querySelectorAll('input[name="gender"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                if (radio.checked) {
                    showSet(radio.value);
                }
            });
        });
    }

    function onCancel() {
        clearError();
        editor.classList.add('d-none');
        dropzone.classList.remove('d-none');
        fileInput.value = '';
    }

    dropzone.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            fileInput.click();
        }
    });
    dropzone.addEventListener('dragover', (event) => {
        event.preventDefault();
        dropzone.classList.add('avatar-cropper-dropzone--active');
    });
    dropzone.addEventListener('dragleave', () => {
        dropzone.classList.remove('avatar-cropper-dropzone--active');
    });
    dropzone.addEventListener('drop', (event) => {
        event.preventDefault();
        dropzone.classList.remove('avatar-cropper-dropzone--active');
        const file = event.dataTransfer?.files?.[0];
        loadFile(file);
    });

    fileInput.addEventListener('change', () => loadFile(fileInput.files?.[0]));
    zoomRange.addEventListener('input', onZoomInput);
    circle.addEventListener('pointerdown', onDragStart);
    circle.addEventListener('pointermove', onDragMove);
    circle.addEventListener('pointerup', onDragEnd);
    circle.addEventListener('pointercancel', onDragEnd);
    saveButton.addEventListener('click', onSave);
    cancelButton.addEventListener('click', onCancel);

    setupIllustratedPicker();
}

export function initAvatarCropper() {
    if (typeof document === 'undefined') {
        return;
    }

    const root = document.getElementById('avatar-cropper');

    if (root) {
        setupAvatarCropper(root);
    }
}

export default initAvatarCropper;
