export const devices = ["computer", "tablet", "mobile"] as const;

export type Device = (typeof devices)[number];

type Size = [width: number, height: number];

/** The size each picture is shown at, in the order of the devices. */
const sizes = {
    "add-next": [[581, 450], [581, 450], [339, 390]],
    "assistant-form": [[1264, 682], [804, 702], [366, 863]],
    "assistant-result": [[1256, 1471], [796, 1495], [366, 1731]],
    "assistant-tip": [[1280, 900], [820, 900], [390, 900]],
    "builder": [[1280, 900], [820, 900], [390, 900]],
    "connect-discord": [[1088, 325], [756, 341], [318, 515]],
    "connect-google": [[1088, 309], [756, 309], [318, 405]],
    "connect-http": [[1088, 488], [756, 520], [318, 766]],
    "connect-telegram": [[1088, 309], [756, 341], [318, 499]],
    "dashboard": [[1280, 900], [820, 1100], [390, 1100]],
    "flow-ai": [[734, 164], [766, 145], [448, 91]],
    "flow-condition": [[734, 340], [766, 337], [448, 201]],
    "flow-connector": [[734, 150], [766, 130], [448, 83]],
    "flow-delay": [[734, 150], [766, 130], [448, 83]],
    "flow-done": [[1280, 900], [820, 900], [600, 900]],
    "flow-filter": [[734, 164], [766, 145], [448, 91]],
    "flow-http": [[734, 164], [766, 145], [448, 91]],
    "flow-loop": [[734, 164], [766, 145], [448, 91]],
    "flow-merge": [[734, 238], [766, 227], [564, 169]],
    "flow-output": [[734, 204], [766, 190], [376, 101]],
    "flow-subworkflow": [[734, 164], [766, 145], [448, 91]],
    "flow-switch": [[734, 426], [766, 431], [448, 255]],
    "flow-transform": [[734, 150], [766, 130], [448, 83]],
    "flow-trigger": [[734, 204], [766, 190], [376, 101]],
    "integrations": [[1152, 3319], [820, 1700], [390, 1300]],
    "monitoring": [[1280, 1300], [820, 1300], [390, 1300]],
    "node-condition": [[288, 761], [288, 761], [288, 761]],
    "node-integration": [[288, 980], [288, 980], [288, 980]],
    "node-trigger": [[288, 758], [288, 758], [288, 758]],
    "panel-ai": [[288, 1038], [288, 1038], [288, 1038]],
    "panel-condition": [[288, 451], [288, 451], [288, 451]],
    "panel-connector": [[288, 1193], [288, 1193], [288, 1193]],
    "panel-delay": [[288, 272], [288, 272], [288, 272]],
    "panel-filter": [[288, 607], [288, 607], [288, 607]],
    "panel-http": [[288, 770], [288, 770], [288, 770]],
    "panel-loop": [[288, 396], [288, 396], [288, 396]],
    "panel-mapping": [[279, 433], [279, 433], [271, 425]],
    "panel-merge": [[288, 611], [288, 611], [288, 611]],
    "panel-output": [[288, 292], [288, 292], [288, 292]],
    "panel-subworkflow": [[288, 327], [288, 327], [288, 327]],
    "panel-switch": [[288, 452], [288, 452], [288, 452]],
    "panel-transform": [[288, 308], [288, 308], [288, 308]],
    "panel-trigger": [[288, 1352], [288, 1266], [288, 1216]],
    "provider-form": [[376, 569], [764, 533], [318, 553]],
    "providers": [[1152, 1648], [820, 1150], [390, 1300]],
    "run-ai": [[560, 413], [796, 413], [366, 453]],
    "run-condition": [[560, 395], [796, 395], [366, 415]],
    "run-dialog": [[536, 500], [536, 500], [376, 500]],
    "run-filter": [[560, 807], [796, 807], [366, 807]],
    "run-form": [[536, 860], [536, 860], [376, 860]],
    "run-loop": [[560, 667], [796, 667], [366, 667]],
    "run-merge": [[560, 433], [796, 433], [366, 473]],
    "run-output": [[560, 373], [796, 373], [366, 373]],
    "run-result": [[1152, 1289], [820, 1700], [390, 1300]],
    "run-subworkflow": [[560, 876], [796, 876], [366, 876]],
    "run-switch": [[560, 287], [796, 287], [366, 287]],
    "run-transform": [[560, 373], [796, 373], [366, 393]],
    "run-trigger": [[560, 367], [796, 367], [366, 387]],
    "template-create": [[1272, 529], [812, 549], [366, 569]],
    "template-detail": [[1280, 1379], [820, 1379], [390, 1300]],
    "template-id": [[1264, 172], [804, 172], [366, 272]],
    "templates": [[1280, 617], [820, 617], [390, 768]],
    "trigger-schedule": [[896, 468], [820, 468], [390, 644]],
    "trigger-webhook": [[896, 800], [820, 800], [390, 1000]],
    "usage": [[1280, 1000], [820, 1000], [390, 1000]],
    "versions": [[896, 272], [820, 272], [390, 288]],
    "workflow-create": [[720, 366], [720, 366], [318, 342]],
    "workflow-edit": [[896, 776], [820, 776], [390, 958]],
    "workflows": [[1280, 620], [820, 620], [390, 900]],
} satisfies Record<string, [Size, Size, Size]>;

export type ImageName = keyof typeof sizes;

const files = import.meta.glob<string>("./images/*/*.webp", {
    eager: true,
    query: "?url",
    import: "default",
});

export function docsImage(name: ImageName, device: Device) {
    const [width, height] = sizes[name][devices.indexOf(device)];

    return { src: files[`./images/${device}/${name}.webp`], width, height };
}
