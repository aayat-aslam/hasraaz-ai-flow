import {
    describe,
    expect,
    it,
} from 'vitest';

import {
    parseWorkflowPackage,
} from './workflowFile';

const validPackage = {
    format: 'hasraaz.workflow',

    format_version: 1,

    checksum: 'a'.repeat(64),

    definition: {
        nodes: [],
        edges: [],
    },
};

describe('Portable workflow files', () => {
    it('accepts a recognized package format', () => {
        expect(
            parseWorkflowPackage(
                JSON.stringify(validPackage),
            ),
        ).toEqual(validPackage);
    });

    it('rejects malformed JSON', () => {
        expect(() =>
            parseWorkflowPackage('{invalid'),
        ).toThrow();
    });

    it('rejects unsupported versions', () => {
        expect(() =>
            parseWorkflowPackage(
                JSON.stringify({
                    ...validPackage,

                    format_version: 2,
                }),
            ),
        ).toThrow();
    });

    it('rejects invalid checksums', () => {
        expect(() =>
            parseWorkflowPackage(
                JSON.stringify({
                    ...validPackage,

                    checksum: 'invalid',
                }),
            ),
        ).toThrow();
    });

    it('rejects invalid graph shapes', () => {
        expect(() =>
            parseWorkflowPackage(
                JSON.stringify({
                    ...validPackage,

                    definition: {},
                }),
            ),
        ).toThrow();
    });

    it('rejects oversized packages', () => {
        expect(() =>
            parseWorkflowPackage(
                'a'.repeat(300_000),
            ),
        ).toThrow();
    });
});