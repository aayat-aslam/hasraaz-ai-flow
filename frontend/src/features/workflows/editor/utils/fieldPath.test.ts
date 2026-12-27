import { expect, it } from "vitest";

import { isFieldPath } from "./fieldPath";

it.each(["$", "message", "customer.name", "items.0.first-name", "a_b"])(
    "accepts %j",
    (path) => expect(isFieldPath(path)).toBe(true)
);

it.each([
    "",
    " ",
    "test contains",
    "message ",
    "message\n",
    ".name",
    "customer.",
    "a..b",
    "$.name",
    "upper(name)",
])("rejects %j", (path) => expect(isFieldPath(path)).toBe(false));
