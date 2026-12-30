// Moves the visible part of a logo to the middle: files often have empty space on one side.
export function centreLogo({ target: image }) {
    const { offsetWidth: width, offsetHeight: height } = image;
    if (!width || !height) return;
    const canvas = document.createElement("canvas");
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext("2d");
    try {
        context.drawImage(image, 0, 0, width, height);
        const { data } = context.getImageData(0, 0, width, height);
        const filled = (x) => {
            for (let y = 0; y < height; y++) if (data[(y * width + x) * 4 + 3] > 20) return true;
        };
        let left = 0;
        let right = width - 1;
        while (left < right && !filled(left)) left++;
        while (right > left && !filled(right)) right--;
        if (left < right) image.style.translate = `${(width - 1 - left - right) / 2}px`;
    } catch {
        // A logo from another address can't be read.
    }
}
