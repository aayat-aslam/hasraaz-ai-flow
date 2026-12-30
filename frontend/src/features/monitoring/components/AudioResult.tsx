import { useEffect, useState } from "react";
import { Download } from "lucide-react";

import { monitoringApi } from "../../../api/monitoringApi";
import type { AudioFile } from "../types/monitoring";

interface Props {
    organizationId: string;
    executionId: string;
    label: string;
    audio: AudioFile;
}

/** A player for the audio of a node. The file needs the user's sign-in, so it is loaded first. */
export default function AudioResult({
    organizationId,
    executionId,
    label,
    audio,
}: Props) {
    const [url, setUrl] = useState("");
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const controller = new AbortController();
        const { signal } = controller;
        let created = "";

        monitoringApi
            .audio(organizationId, executionId, audio.file, signal)
            .then((file) => {
                if (signal.aborted) return;

                created = URL.createObjectURL(file);
                setUrl(created);
            })
            .catch(() => {
                if (!signal.aborted) setFailed(true);
            });

        return () => {
            controller.abort();
            if (created) URL.revokeObjectURL(created);
        };
    }, [organizationId, executionId, audio.file]);

    if (failed) {
        return (
            <p role="alert" className="text-sm text-gray-700">
                The audio is not available. Audio files are kept for 7 days.
            </p>
        );
    }

    if (!url) {
        return (
            <p role="status" className="text-sm text-gray-700">
                Loading audio...
            </p>
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-4 rounded-lg border border-slate-200 bg-white p-3">
            <audio
                controls
                src={url}
                aria-label={label}
                className="h-10 w-full max-w-md min-w-0"
            />

            <a
                href={url}
                download={audio.name}
                className="inline-flex items-center gap-1 text-sm font-medium text-brand-blue hover:text-brand-blue-dark"
            >
                <Download aria-hidden="true" size={16} />
                Download
            </a>
        </div>
    );
}
