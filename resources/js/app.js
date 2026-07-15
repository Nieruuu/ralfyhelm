import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

/**
 * Downscale an image File in the browser before it is uploaded.
 *
 * Tuned to avoid the pathologically slow paths on Safari / iOS WebKit:
 *   1. Downscale *during* decode via createImageBitmap's resize options, so a
 *      48 MP phone photo is never fully rasterised (~190 MB) in memory — the
 *      cause of the iOS Safari memory stalls.
 *   2. Resample at 'medium' quality — WebKit's 'high' path is dramatically
 *      slower for large downscales (the cause of the multi-second Mac stalls).
 *   3. Race the whole pipeline against a timeout so a slow device can never
 *      hang the upload; on timeout we throw and the caller sends the original
 *      (the server still validates + resizes it).
 *
 * Returns a (usually much smaller) File, or throws so the caller can fall back
 * to uploading the original.
 */
const RESIZE_TIMEOUT_MS = 10000;

async function resizeImageForUpload(file, maxDim) {
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!allowed.includes(file.type)) {
        throw new Error('Unsupported type: ' + (file.type || 'unknown'));
    }
    if (typeof createImageBitmap !== 'function') {
        throw new Error('createImageBitmap unsupported');
    }

    let timer;
    const timeout = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error('resize timed out')), RESIZE_TIMEOUT_MS);
    });

    try {
        return await Promise.race([downscaleImageFile(file, maxDim), timeout]);
    } finally {
        clearTimeout(timer);
    }
}

async function downscaleImageFile(file, maxDim) {
    // Read the source size cheaply (parse the header; no full decode). Falls
    // back to a lightweight <img> probe for formats we don't parse.
    let dims;
    try {
        dims = await readImageHeaderSize(file);
    } catch (e) {
        dims = await readImageSizeViaElement(file);
    }
    if (!dims || !dims.width || !dims.height) {
        throw new Error('could not read image dimensions');
    }

    // Already inside the box → upload the original bytes untouched (no re-encode).
    if (Math.max(dims.width, dims.height) <= maxDim) {
        return file;
    }

    // Constrain only the longer side and let the decoder preserve aspect ratio.
    // Passing a single dimension makes distortion impossible regardless of how
    // the engine orders EXIF-orientation vs. resize.
    const resizeOpts = dims.width >= dims.height
        ? { resizeWidth: maxDim }
        : { resizeHeight: maxDim };

    let bitmap;
    try {
        bitmap = await createImageBitmap(file, {
            ...resizeOpts,
            resizeQuality: 'medium',
            imageOrientation: 'from-image',
        });
    } catch (e) {
        // Old engine rejected the options bag — decode at full size; the canvas
        // step still downscales and the timeout still bounds the runtime.
        bitmap = await createImageBitmap(file);
    }

    // Refit using the bitmap's *actual* dimensions so the result always lands
    // inside the box, whether or not the engine honoured the resize hints.
    const fit = Math.min(maxDim / bitmap.width, maxDim / bitmap.height, 1);
    const outW = Math.max(1, Math.round(bitmap.width * fit));
    const outH = Math.max(1, Math.round(bitmap.height * fit));

    const canvas = document.createElement('canvas');
    canvas.width = outW;
    canvas.height = outH;
    const ctx = canvas.getContext('2d');
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'medium';
    ctx.drawImage(bitmap, 0, 0, outW, outH);
    if (bitmap.close) bitmap.close();

    // Keep PNG as PNG so transparency survives; JPEG/WebP stay lossy.
    const outType = file.type === 'image/png' ? 'image/png' : file.type;
    const quality = outType === 'image/png' ? undefined : 0.82;

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, outType, quality));
    canvas.width = 0;
    canvas.height = 0; // release the backing store early

    if (!blob || blob.size >= file.size) {
        return file; // re-encode didn't help — keep the smaller original
    }
    return new File([blob], file.name, { type: outType, lastModified: Date.now() });
}

/**
 * Read pixel dimensions from a JPEG or PNG header without decoding the image.
 * Throws for anything it can't parse (caller falls back to an <img> probe).
 */
async function readImageHeaderSize(file) {
    const buf = await file.arrayBuffer();
    const view = new DataView(buf);
    const len = view.byteLength;

    // PNG: 8-byte signature, then IHDR with width @16 and height @20 (big-endian).
    if (len >= 24 && view.getUint32(0) === 0x89504e47) {
        return { width: view.getUint32(16), height: view.getUint32(20) };
    }

    // JPEG: starts with SOI (FFD8); walk the segments to the Start-Of-Frame.
    if (len >= 4 && view.getUint16(0) === 0xffd8) {
        let offset = 2;
        while (offset + 9 < len) {
            if (view.getUint8(offset) !== 0xff) {
                offset++;
                continue;
            }
            const marker = view.getUint8(offset + 1);
            // SOF0-SOF15 carry the dimensions (skip DHT=C4, JPG=C8, DAC=CC).
            if (marker >= 0xc0 && marker <= 0xcf && marker !== 0xc4 && marker !== 0xc8 && marker !== 0xcc) {
                return {
                    height: view.getUint16(offset + 5),
                    width: view.getUint16(offset + 7),
                };
            }
            // Markers without a payload: SOI/EOI (D8/D9) and RSTn (D0-D7).
            if (marker === 0xd8 || marker === 0xd9 || (marker >= 0xd0 && marker <= 0xd7)) {
                offset += 2;
                continue;
            }
            // Everything else is followed by a 2-byte segment length.
            const segLen = view.getUint16(offset + 2);
            if (segLen < 2) break;
            offset += 2 + segLen;
        }
    }

    throw new Error('unsupported header');
}

/** Fallback size probe using an <img> element (works for any decodable image). */
function readImageSizeViaElement(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            const dims = { width: img.naturalWidth, height: img.naturalHeight };
            URL.revokeObjectURL(url);
            dims.width && dims.height ? resolve(dims) : reject(new Error('no natural size'));
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('image failed to load'));
        };
        img.src = url;
    });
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
