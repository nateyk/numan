import react from '@vitejs/plugin-react';
import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { after, test } from 'node:test';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

const server = await createServer({
    configFile: false,
    optimizeDeps: { noDiscovery: true, include: [] },
    plugins: [react()],
    resolve: { alias: { '@': resolve('resources/js') } },
    server: { middlewareMode: true, hmr: false },
});
after(() => server.close());
const { default: FreightDetailsCard } = await server.ssrLoadModule(
    '/resources/js/components/freight/freight-details-card.tsx',
);
const { freightPostingAge } = await server.ssrLoadModule(
    '/resources/js/lib/freight-dates.ts',
);

test('marks freight as new for 24 hours and highlights listings older than 70 days', () => {
    const now = Date.parse('2026-12-14T12:00:00Z');
    const age = (published_at) => freightPostingAge({ published_at }, now);

    assert.equal(age('2026-12-13T12:00:01Z').isNew, true);
    assert.equal(age('2026-12-13T12:00:00Z').isNew, false);
    assert.equal(age('2026-10-05T12:00:00Z').isOlder, false);
    assert.equal(age('2026-10-05T11:59:59Z').isOlder, true);
    assert.equal(age('2026-09-30T12:00:00Z').days, 75);
    assert.equal(age('2026-12-14T12:00:01Z'), null);
    assert.equal(age('invalid'), null);
    assert.equal(
        freightPostingAge({ created_at: '2026-12-14T11:00:00Z' }, now).isNew,
        false,
    );
});

const post = {
    status: 'active',
    origin: {
        name: 'Djibouti',
        region_name: 'Djibouti',
        latitude: 11.6,
        longitude: 43.1,
    },
    destination: {
        name: 'Wolkite',
        region_name: 'Central Ethiopia',
        latitude: 8.3,
        longitude: 37.8,
    },
    item_name: '40FT Container',
    cargo_type: { name: 'General Cargo' },
    actual_weight: '360.00',
    weight_unit: 'quintal',
    tariff_weight: '400',
    tariff_weight_unit: 'quintal',
    tariff_amount: '1050.00',
    tariff_currency: 'ETB',
    truck_type: { name: 'Flatbed' },
    truck_count: 39,
    schedule_type: 'one_time',
    pickup_date: '2026-10-31',
    pickup_time: '14:27',
    created_at: '2026-10-21T12:40:11Z',
    route_snapshot: null,
    origin_site_note: 'Loading gate 2',
    destination_site_note: 'Call at arrival',
    cargo_description: 'Handle carefully',
    insurance_required: true,
    insurance_value: '50000',
    depreciation_rate: '2',
};

test('renders the complete freight load sheet with separate actual and tariff weights', () => {
    const html = renderToStaticMarkup(
        React.createElement(FreightDetailsCard, { post }),
    );
    for (const value of [
        'Route &amp; pickup',
        'Cargo &amp; truck',
        'General Cargo',
        '360.00 quintal',
        '400 quintal',
        'ETB 1050.00',
        'Flatbed × 39',
        'Direct offer',
        '14:27',
        'Loading gate 2',
        'Call at arrival',
        'Handle carefully',
        'ETB 50000',
        '2%',
        'Show route map',
    ]) {
        assert.ok(html.includes(value), `Missing ${value}`);
    }
    assert.ok(!html.includes('one_time'));
});

test('handles missing data without exposing invalid values or an unusable map', () => {
    const html = renderToStaticMarkup(
        React.createElement(FreightDetailsCard, { post: {} }),
    );
    assert.ok(html.includes('Cargo not specified'));
    assert.ok(html.includes('Flexible'));
    assert.ok(!/undefined|Invalid Date|NaN|Show route map/.test(html));
});

test('offers a collapsed inline map below the pickup and delivery notes', () => {
    const html = renderToStaticMarkup(
        React.createElement(FreightDetailsCard, { post }),
    );
    assert.match(html, /aria-expanded="false"/);
    assert.doesNotMatch(
        html,
        /aria-haspopup="dialog"|Expanded freight route map/,
    );
    const notesSection = html.match(
        /<section aria-labelledby="freight-site-notes-heading"[^>]*>(.*?)<\/section>/,
    )?.[1];
    assert.ok(notesSection);
    assert.match(notesSection, /<\/dl>.*Show route map/);
});

test('offers the route map when the listing has no site notes', () => {
    const html = renderToStaticMarkup(
        React.createElement(FreightDetailsCard, {
            post: {
                ...post,
                origin_site_note: null,
                destination_site_note: null,
            },
        }),
    );
    assert.match(html, /Pickup &amp; delivery notes.*Show route map/);
});

test('keeps pickup and delivery notes separate from the cargo and route panels', () => {
    const html = renderToStaticMarkup(
        React.createElement(FreightDetailsCard, { post }),
    );
    assert.match(
        html,
        /<section aria-labelledby="freight-site-notes-heading".*Pickup &amp; delivery notes.*Loading gate 2.*Call at arrival/,
    );
});
