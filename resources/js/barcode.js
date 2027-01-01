import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import file from 'zxing-wasm/reader/zxing_reader.wasm?url';

/** Finds barcodes and QR codes in a picture, on the device itself (zxing-wasm, MIT). The same on every phone, also an iPhone. */
export const openReader = () => prepareZXingModule({ overrides: { locateFile: (path, folder) => (path.endsWith('.wasm') ? file : folder + path) }, fireImmediately: true });

const OPTIONS = { formats: ['Code128', 'QRCode', 'EAN13', 'EAN8', 'UPCA', 'UPCE', 'Code39'], tryHarder: true, tryRotate: true, maxNumberOfSymbols: 8 };
const canvas = document.createElement('canvas');
const pen = canvas.getContext('2d', { willReadFrequently: true });

/** The code nearest to the middle of this part of a video or photo, or an empty text. */
export async function readCode(source, { x, y, width, height }, most = 1280) {
    const scale = Math.min(1, most / Math.max(width, height));
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    pen.drawImage(source, x, y, width, height, 0, 0, canvas.width, canvas.height);
    const far = ({ position: p }) => Math.hypot((p.topLeft.x + p.bottomRight.x - canvas.width) / 2, (p.topLeft.y + p.bottomRight.y - canvas.height) / 2);
    const found = (await readBarcodes(pen.getImageData(0, 0, canvas.width, canvas.height), OPTIONS)).filter((r) => r.isValid && r.text.trim());
    return found.sort((a, b) => far(a) - far(b))[0]?.text.trim() ?? '';
}
