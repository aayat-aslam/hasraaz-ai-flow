const MAX_SIDE = 1600;

/**
 * A photo small enough to upload. Phones take photos that are too large, and
 * this also drops hidden details such as the location.
 */
export async function shrinkImage(file: File): Promise<Blob> {
    const image = await createImageBitmap(file);

    try {
        const scale = Math.min(1, MAX_SIDE / Math.max(image.width, image.height));
        const canvas = document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(image.width * scale));
        canvas.height = Math.max(1, Math.round(image.height * scale));

        const context = canvas.getContext("2d");

        if (!context) throw new Error("No canvas.");

        // JPEG has no transparency, which would turn black.
        context.fillStyle = "#fff";
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.imageSmoothingQuality = "high";
        context.drawImage(image, 0, 0, canvas.width, canvas.height);

        return await new Promise((resolve, reject) =>
            canvas.toBlob(
                (blob) =>
                    blob ? resolve(blob) : reject(new Error("No image.")),
                "image/jpeg",
                0.85
            )
        );
    } finally {
        image.close();
    }
}
