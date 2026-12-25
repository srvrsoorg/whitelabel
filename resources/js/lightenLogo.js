const finished = new Map();

// A copy of the logo whose dark letters are light, for a dark background without a dark logo.
export function lightenLogo(src) {
    if (!finished.has(src)) finished.set(src, lighten(src).catch(() => src));
    return finished.get(src);
}

async function lighten(src) {
    const image = new Image();
    image.src = src;
    await image.decode();
    const scale = Math.min(1, 800 / image.naturalWidth);
    const canvas = document.createElement("canvas");
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    const context = canvas.getContext("2d");
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    const picture = context.getImageData(0, 0, canvas.width, canvas.height);
    const { data } = picture;
    // A picture with its own background is readable as it is.
    const corners = [3, (canvas.width - 1) * 4 + 3, data.length - canvas.width * 4 + 3, data.length - 1];
    if (corners.every((i) => data[i] > 200)) return src;
    for (let i = 0; i < data.length; i += 4) {
        if (data[i + 3]) lightenPixel(data, i);
    }
    context.putImageData(picture, 0, 0);
    return canvas.toDataURL();
}

const linear = (value) => (value / 255) ** 2.2;

// Keeps the colour and turns only the lightness around.
function lightenPixel(data, i) {
    const [r, g, b] = [data[i], data[i + 1], data[i + 2]];
    if (0.2126 * linear(r) + 0.7152 * linear(g) + 0.0722 * linear(b) > 0.1) return;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const shift = Math.min(255 - max - min, 235 - max);
    if (shift <= 0) return;
    data[i] = r + shift;
    data[i + 1] = g + shift;
    data[i + 2] = b + shift;
}
