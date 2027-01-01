import { act, cleanup, renderHook } from "@testing-library/react";
import { AxiosError, type AxiosResponse } from "axios";
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { workflowApi } from "../../../../api/workflowApi";
import { tellUser } from "../../../../utils/dialog";
import { waitForSave } from "../utils/pendingSaves";
import { useWorkflowAutosave } from "./useWorkflowAutosave";

import type {
    Workflow,
    WorkflowDefinition,
} from "../../types/workflow";

vi.mock("../../../../utils/dialog", () => ({ tellUser: vi.fn() }));

vi.mock("../../../../api/workflowApi", () => ({
    workflowApi: { saveDraft: vi.fn(), publish: vi.fn() },
}));

const saveDraft = vi.mocked(workflowApi.saveDraft);
const publish = vi.mocked(workflowApi.publish);

const draft = (step: number): WorkflowDefinition => ({
    nodes: [],
    edges: [],
    settings: { step },
});

const workflow = (revision: number, update = true): Workflow => ({
    id: "wf",
    organization_id: "org",
    name: "Test",
    description: null,
    status: "draft",
    draft_definition: draft(0),
    published_version_id: null,
    created_at: "",
    updated_at: "",
    revision,
    can: { update, publish: true, delete: true, execute: true },
});

const failure = (status: number, message: string) =>
    new AxiosError(message, undefined, undefined, undefined, {
        status,
        data: { message },
    } as AxiosResponse);

const start = (initial = workflow(0)) =>
    renderHook(
        ({ step, paused }) =>
            useWorkflowAutosave(initial, draft(step), paused),
        { initialProps: { step: 0, paused: false } }
    );

const wait = (ms: number) =>
    act(() => vi.advanceTimersByTimeAsync(ms));

describe("useWorkflowAutosave", () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.resetAllMocks();

        // The API raises the revision by one on every save.
        saveDraft.mockImplementation(async (_id, _draft, revision) =>
            workflow(revision + 1)
        );
    });

    afterEach(() => {
        cleanup();
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it("saves once after the user stops editing", async () => {
        const hook = start();

        await wait(5000);
        expect(saveDraft).not.toHaveBeenCalled();

        hook.rerender({ step: 1, paused: false });
        await wait(500);
        hook.rerender({ step: 2, paused: false });
        await wait(899);
        expect(saveDraft).not.toHaveBeenCalled();

        await wait(1);
        expect(saveDraft).toHaveBeenCalledExactlyOnceWith(
            "wf", draft(2), 0, "org"
        );
        expect(hook.result.current.dirty).toBe(false);
    });

    it("sends the newest revision with the next save", async () => {
        const hook = start();

        hook.rerender({ step: 1, paused: false });
        await wait(900);
        hook.rerender({ step: 2, paused: false });
        await wait(900);

        expect(saveDraft.mock.calls.map((call) => call[2])).toEqual([0, 1]);
    });

    it("does not save while paused or without permission", async () => {
        const paused = start();
        paused.rerender({ step: 1, paused: true });

        const viewer = start(workflow(0, false));
        viewer.rerender({ step: 1, paused: false });

        await wait(5000);
        expect(saveDraft).not.toHaveBeenCalled();
    });

    it("stops after a failed save and resumes after an edit", async () => {
        saveDraft.mockRejectedValueOnce(failure(422, "Too large."));
        const hook = start();

        hook.rerender({ step: 1, paused: false });
        await wait(5000);
        expect(saveDraft).toHaveBeenCalledOnce();
        expect(hook.result.current.saveError).toBe("Too large.");

        hook.rerender({ step: 2, paused: false });
        await wait(900);
        expect(saveDraft).toHaveBeenCalledTimes(2);
        expect(hook.result.current.saveError).toBeNull();
    });

    it("never saves again after a conflict", async () => {
        saveDraft.mockRejectedValue(failure(409, "Changed."));
        const hook = start();

        hook.rerender({ step: 1, paused: false });
        await wait(900);
        hook.rerender({ step: 2, paused: false });
        await wait(5000);
        hook.unmount();
        await wait(0);

        expect(hook.result.current.conflict).toBe(true);
        expect(saveDraft).toHaveBeenCalledOnce();
    });

    it("keeps saving after a failed publish", async () => {
        publish.mockRejectedValueOnce(failure(422, "No trigger."));
        const hook = start();

        await act(() => hook.result.current.publish());
        expect(hook.result.current.publishError).toBe("No trigger.");

        hook.rerender({ step: 1, paused: false });
        expect(hook.result.current.publishError).toBeNull();

        await wait(900);
        expect(saveDraft).toHaveBeenCalledOnce();
    });

    it("saves the last change when the editor closes", async () => {
        const hook = start();

        hook.rerender({ step: 1, paused: false });
        hook.unmount();
        await waitForSave("wf");

        expect(saveDraft).toHaveBeenCalledExactlyOnceWith(
            "wf", draft(1), 0, "org"
        );
    });

    it("closes during a save without losing or repeating work", async () => {
        const hook = start();
        let finish = () => {};

        saveDraft.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    finish = () => resolve(workflow(1));
                })
        );

        hook.rerender({ step: 1, paused: false });
        await wait(900);
        hook.rerender({ step: 2, paused: false });
        hook.unmount();
        finish();
        await waitForSave("wf");

        expect(
            saveDraft.mock.calls.map((call) => [call[1], call[2]])
        ).toEqual([[draft(1), 0], [draft(2), 1]]);
    });

    it("does not save on closing when nothing changed", async () => {
        start().unmount();
        await waitForSave("wf");

        expect(saveDraft).not.toHaveBeenCalled();
    });

    it("tells the user when the closing save fails", async () => {
        saveDraft.mockRejectedValueOnce(new Error("offline"));
        const hook = start();

        hook.rerender({ step: 1, paused: false });
        hook.unmount();
        await waitForSave("wf");

        expect(tellUser).toHaveBeenCalledOnce();
    });
});
