import { api } from "../services/api";

const SIZE = 256;

export const avatarUrl = (avatar: string) =>
    `${api.defaults.baseURL ?? ""}/avatars/${avatar}`;

/**
 * The middle of a photo as a small square. Phones take photos that are too
 * large to upload, and this also drops hidden details such as the location.
 */
export async function squarePhoto(file: File): Promise<Blob> {
    const image = await createImageBitmap(file);

    try {
        const canvas = document.createElement("canvas");
        canvas.width = SIZE;
        canvas.height = SIZE;

        const context = canvas.getContext("2d");

        if (!context) throw new Error("No canvas.");

        // JPEG has no transparency, which would turn black.
        context.fillStyle = "#fff";
        context.fillRect(0, 0, SIZE, SIZE);
        context.imageSmoothingQuality = "high";

        const side = Math.min(image.width, image.height);

        context.drawImage(
            image,
            (image.width - side) / 2,
            (image.height - side) / 2,
            side,
            side,
            0,
            0,
            SIZE,
            SIZE
        );

        return await new Promise((resolve, reject) =>
            canvas.toBlob(
                (blob) =>
                    blob ? resolve(blob) : reject(new Error("No image.")),
                "image/jpeg",
                0.9
            )
        );
    } finally {
        image.close();
    }
}
