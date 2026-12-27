/** Prices and costs are stored in millionths of a dollar. */
export const usd = (micros: number) =>
    (micros / 1_000_000).toLocaleString("en-US", {
        style: "currency",
        currency: "USD",
        maximumFractionDigits: 6,
    });
