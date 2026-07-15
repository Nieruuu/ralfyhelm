import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

/**
 * Downscale an image File in the browser before it is uploaded.
 *
 * Returns a (usually much smaller) File. Throws when the image can't be
 * decoded/resized so the caller can fall back to uploading the original —
 * the server still validates and resizes as a safety net.
 */
async function resizeImageForUpload(file, maxDim) {
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!allowed.includes(file.type)) {
        throw new Error('Unsupported type: ' + (file.type || 'unknown'));
    }
    if (typeof createImageBitmap !== 'function') {
        throw new Error('createImageBitmap unsupported');
    }

    // Decode with EXIF orientation baked in so portrait photos don't rotate.
    let bitmap;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (e) {
        // Older engines may reject the options bag — retry without it.
        bitmap = await createImageBitmap(file);
    }

    const { width, height } = bitmap;
    const ratio = Math.min(maxDim / width, maxDim / height, 1);

    // Already within bounds → keep the original bytes, don't re-encode.
    if (ratio >= 1) {
        if (bitmap.close) bitmap.close();
        return file;
    }

    const w = Math.round(width * ratio);
    const h = Math.round(height * ratio);

    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(bitmap, 0, 0, w, h);
    if (bitmap.close) bitmap.close();

    // Keep PNG as PNG so transparency survives; JPEG/WebP stay lossy.
    const outType = file.type === 'image/png' ? 'image/png' : file.type;
    const quality = outType === 'image/png' ? undefined : 0.82;

    const blob = await new Promise((resolve, reject) => {
        canvas.toBlob(
            (b) => (b ? resolve(b) : reject(new Error('toBlob returned null'))),
            outType,
            quality,
        );
    });

    // If re-encoding somehow grew the file, keep the smaller original.
    if (blob.size >= file.size) {
        return file;
    }

    return new File([blob], file.name, { type: outType, lastModified: Date.now() });
}

document.addEventListener('alpine:init', () => {
    function fmtNum(n) {
        return n > 0 ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
    }

    // Reusable Alpine.js component for money inputs with dot-thousand formatting.
    Alpine.data('moneyField', (wireProp, initialVal, deferred = false) => ({
        init() {
            const n = parseInt(initialVal) || 0;
            const inp = this.$el.tagName === 'INPUT'
                ? this.$el
                : this.$el.querySelector('input');

            if (inp && n > 0) inp.value = fmtNum(n);

            if (wireProp && this.$wire) {
                this.$wire.$watch(wireProp, (v) => {
                    const n2 = Math.round(parseFloat(v) || 0);
                    const inp2 = this.$el.tagName === 'INPUT'
                        ? this.$el
                        : this.$el.querySelector('input');
                    if (inp2 && inp2 !== document.activeElement) {
                        inp2.value = n2 > 0 ? fmtNum(n2) : '';
                    }
                });
            }
        },

        handleInput(event) {
            const el = event.target;
            const raw = el.value.replace(/[^0-9]/g, '');
            const n = parseInt(raw) || 0;
            el.value = n > 0 ? fmtNum(n) : (raw ? raw : '');
            if (wireProp && this.$wire) {
                this.$wire.set(wireProp, n || null, !deferred);
            }
        },
    }));

    // Resizes a picked image in the browser, then hands the smaller file to
    // Livewire via $wire.upload(). Replaces wire:model on the file input so
    // the network only ever carries the downscaled image, not the raw photo.
    Alpine.data('imageUploader', (wireProp = 'image', maxDim = 800) => ({
        processing: false,
        statusText: '',

        async handleFile(event) {
            const file = event.target.files && event.target.files[0];
            if (!file) return;

            this.processing = true;
            this.statusText = 'Mengecilkan gambar...';

            let toUpload = file;
            try {
                toUpload = await resizeImageForUpload(file, maxDim);
            } catch (e) {
                // Decode/resize failed (e.g. HEIC on Chrome, or JS quirk) →
                // upload the original; the server validates and resizes it.
                console.warn('[imageUploader] client resize skipped:', e);
                toUpload = file;
            }

            this.statusText = 'Mengupload gambar...';
            this.$wire.upload(
                wireProp,
                toUpload,
                () => { this.processing = false; }, // finished
                () => { this.processing = false; }, // error
            );
        },
    }));
});
