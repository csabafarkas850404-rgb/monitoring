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
     * Egy <img>.src-nek ugyanarra a string-re állítása nem vált ki új
     * letöltést/rerendert a böngészőben - ezért kell egy cache-busting query
     * paraméter minden frissítéskor.
     */
    function withCacheBuster(url) {
        const separator = url.includes('?') ? '&' : '?';
        return `${url}${separator}v=${Date.now()}`;
    }

    function applyAvatarUrl(url) {
        const bustedUrl = withCacheBuster(url);
        root.querySelector('[data-remove-avatar]')?.classList.remove('d-none');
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
