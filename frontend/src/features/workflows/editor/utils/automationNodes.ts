export const AUTOMATION_NODES = {

    http: {
        label: 'HTTP Request',
        description: 'Call an approved external API',
        color: '#0ea5e9',
        defaults: {
            method: 'GET',
            url: '',
        },
    },

    switch: {
        label: 'Switch',
        description: 'Route data to multiple branches',
        color: '#f59e0b',
        defaults: {
            switch_field: 'category',
            cases_json: JSON.stringify([
                {
                    id: 'first',
                    value: 'first',
                },
                {
                    id: 'second',
                    value: 'second',
                },
            ]),
        },
    },

    loop: {
        label: 'Loop',
        description: 'Map a bounded collection',
        color: '#8b5cf6',
        defaults: {
            collection_field: '$',
            item_field: '$',
            max_items: '100',
        },
    },

    merge: {
        label: 'Merge',
        description: 'Combine active predecessor outputs',
        color: '#6366f1',
        defaults: {},
    },

    filter: {
        label: 'Filter',
        description: 'Filter collection items',
        color: '#14b8a6',
        defaults: {
            collection_field: '$',
            max_items: '100',
            rules_mode: 'all',
            rules_json: JSON.stringify([
                {
                    field: 'active',
                    operator: 'equals',
                    value: true,
                },
            ]),
        },
    },

    delay: {
        label: 'Delay',
        description: 'Wait without occupying a worker',
        color: '#64748b',
        defaults: {
            seconds: '30',
        },
    },

};