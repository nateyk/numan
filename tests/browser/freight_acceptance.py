"""Real Chromium acceptance for the local, synthetic Numan Freight flow.

Run only against the dedicated browser-acceptance database. This suite logs in
through the normal UI, changes freight state through visible controls and
checks that private contact data is absent until a reveal is confirmed.
"""

import json
import os
import re
import sys
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]
FIXTURES = ROOT / "storage/app/browser-acceptance/fixtures.json"
EVIDENCE = ROOT / "storage/app/browser-acceptance/evidence"
BASE_URL = os.environ.get("BROWSER_ACCEPTANCE_URL", "http://127.0.0.1:8000")
PASSWORD = os.environ.get("BROWSER_ACCEPTANCE_PASSWORD", "")
RESULTS = {}


def sign_in(page, email):
    page.goto(f"{BASE_URL}/login", wait_until="domcontentloaded")
    page.locator("#email").fill(email)
    page.locator("#password").fill(PASSWORD)
    page.locator('[data-test="login-button"]').click()
    page.wait_for_url(lambda url: "/login" not in str(url), timeout=20000)


def assert_public_brand(page):
    brand = page.locator(
        'header a[aria-label="Numan Freight — browse freight"]'
    )
    expect(brand).to_be_visible()
    symbol = brand.locator('img[src="/brand/numanfreight-symbol.svg"]')
    expect(symbol).to_be_visible()
    assert symbol.evaluate(
        "(img) => img.complete && img.naturalWidth > 0"
    ), "Numan Freight's brand symbol must load"
    wordmark = brand.locator(
        'img[src="/brand/numanfreight-wordmark.svg"], '
        'img[src="/brand/numanfreight-wordmark-white.svg"]'
    )
    expect(wordmark).to_have_count(2)
    assert wordmark.evaluate_all(
        "(images) => images.some(img => img.complete && img.naturalWidth > 0 "
        "&& img.getBoundingClientRect().width > 0 "
        "&& getComputedStyle(img).display !== 'none')"
    ), "The official wordmark must be visible"
    expect(brand.locator('svg.lucide-truck')).to_have_count(0)


def assert_freight_details_layout(page, *, side_by_side=False):
    """The desktop panels align side by side and stack on narrow screens."""
    cargo = page.locator("#freight-cargo-heading").bounding_box()
    route = page.locator("#freight-route-heading").bounding_box()
    assert cargo and route
    if side_by_side:
        assert abs(route["y"] - cargo["y"]) <= 2
        assert route["x"] >= cargo["x"] + cargo["width"]
    else:
        assert route["y"] >= cargo["y"] + cargo["height"]
    expect(page.get_by_role("link", name="Back to Freight")).to_have_attribute("href", "/freight")
    for heading in ("freight-cargo-heading", "freight-route-heading"):
        facts = page.locator(
            f'section[aria-labelledby="{heading}"] dl > div'
        )
        assert facts.count() >= 3, f"{heading}: missing freight facts"
        first = facts.nth(0).bounding_box()
        second = facts.nth(1).bounding_box()
        assert first and second
        assert second["y"] >= first["y"] + first["height"] - 2, (
            f"{heading}: facts must stack vertically, not side by side"
        )
        assert abs(second["x"] - first["x"]) <= 2, (
            f"{heading}: facts must share the same left edge"
        )
        for row in (facts.nth(0), facts.nth(1)):
            label = row.locator("dt").bounding_box()
            value = row.locator("dd").bounding_box()
            assert label and value
            assert value["x"] >= label["x"] + label["width"] - 2, (
                f"{heading}: label and value must share a compact horizontal row"
            )
        # Descriptions and long names may wrap across several lines. Test
        # vertical spacing independently of the amount of cargo text.
        for row in facts.all():
            padding = row.evaluate(
                """node => {
                    const style = getComputedStyle(node);
                    return parseFloat(style.paddingTop) + parseFloat(style.paddingBottom);
                }"""
            )
            assert padding <= 12.5, (
                f"{heading}: excessive vertical padding ({padding}px)"
            )
        short_fact = facts.filter(
            has=page.get_by_text(
                "Weight" if heading == "freight-cargo-heading" else "Pickup window",
                exact=True,
            )
        )
        expect(short_fact).to_have_count(1)
        box = short_fact.bounding_box()
        assert box and box["height"] <= 48, (
            f"{heading}: a short fact must remain compact"
        )
    pickup = page.locator('section[aria-labelledby="freight-route-heading"] dl > div').filter(
        has=page.get_by_text("Pickup date", exact=True)
    )
    expect(pickup.locator("dd > span")).to_have_count(0)
    assert page.evaluate(
        "document.documentElement.scrollWidth <= window.innerWidth + 2"
    ), "Freight details introduce horizontal overflow"


def assert_compact_discovery_card(page, fixtures):
    """The listing exposes the essential load facts in compact, aligned rows."""
    card = page.locator('[data-test="freight-discovery-card"]').filter(
        has=page.locator(f'a[href="/freight/{fixtures["contact_ulid"]}"]')
    )
    expect(card).to_have_count(1)
    expect(card.get_by_role("heading")).to_be_visible()
    facts = card.locator('dl[aria-label="Freight summary"] > div')
    assert facts.locator("dt").all_text_contents() == [
        "Cargo", "Weight", "Truck", "Tariff", "Pickup"
    ]
    expect(facts.nth(0).locator("dd")).to_have_text("Browser contact freight")
    expect(facts.nth(1).locator("dd")).to_have_text(re.compile(r"400(?:\.0+)? quintal"))
    previous = None
    for fact in facts.all():
        row = fact.bounding_box()
        label = fact.locator("dt").bounding_box()
        value = fact.locator("dd").bounding_box()
        assert row and label and value
        assert value["x"] >= label["x"] + label["width"] - 2
        if previous:
            assert row["y"] >= previous["y"] + previous["height"] - 2
            assert abs(row["x"] - previous["x"]) <= 2
        previous = row
        padding = fact.evaluate(
            """node => {
                const style = getComputedStyle(node);
                return parseFloat(style.paddingTop) + parseFloat(style.paddingBottom);
            }"""
        )
        assert padding <= 8.5, f"Discovery fact has excessive padding: {padding}px"
    expect(card.get_by_role("link", name=re.compile(r"View details for"))).to_have_count(1)
    assert page.evaluate(
        "document.documentElement.scrollWidth <= window.innerWidth + 2"
    ), "Freight discovery introduces horizontal overflow"
    for key in ("consignor_phone", "consignor_secondary_phone", "consignor_whatsapp",
                "consignor_secondary_whatsapp", "consignor_email"):
        assert fixtures[key] not in page.content()


def assert_location_autocomplete(page):
    """Changing or clearing a query must never resurrect an outdated result."""
    calls = []

    def respond(route):
        from urllib.parse import parse_qs, urlparse

        params = parse_qs(urlparse(route.request.url).query)
        term = params["q"][0]
        calls.append((term, params.get("local_only")))
        route.fulfill(
            json={"locations": [{
                "id": 123 if term == "Adama" else 456,
                "name": term,
                "region_name": "Oromia",
                "type": "town",
            }]}
        )

    pattern = "**/locations/search?*"
    page.route(pattern, respond)
    try:
        field = page.get_by_role("combobox", name="Origin location")
        field.fill("Adama")
        expect(page.get_by_role("option", name=re.compile("Adama"))).to_be_visible()
        field.fill("Hawassa")
        expect(page.get_by_role("option", name=re.compile("Adama"))).to_have_count(0)
        expect(page.get_by_role("option", name=re.compile("Hawassa"))).to_be_visible()
        field.fill("Semera")
        page.get_by_role("button", name="Clear Origin location").click()
        expect(field).to_have_value("")
        expect(page.get_by_role("option", name=re.compile("Hawassa"))).to_have_count(0)
        expect(page.get_by_role("button", name="Search OpenStreetMap")).to_have_count(0)
        assert calls and all(local == ["1"] for _, local in calls)
    finally:
        page.unroute(pattern, respond)


def owner_row(page, ulid):
    return page.locator("tbody tr").filter(
        has=page.locator(f'a[href="/freight/{ulid}"]')
    )


def owner_card(page, ulid):
    return page.locator('[data-slot="card"]:visible').filter(
        has=page.locator(f'a[href="/freight/{ulid}"]')
    )


def menu_action(page, container, name):
    container.locator('button[aria-label^="More actions for"]').click()
    expect(page.get_by_role("menuitem", name=name)).to_be_visible()
    page.get_by_role("menuitem", name=name).click()


def confirm_dialog(page, label):
    dialog = page.get_by_role("dialog")
    expect(dialog).to_be_visible()
    dialog.get_by_role("button", name=label, exact=True).click()
    expect(dialog).to_be_hidden()


def desktop_owner_flow(browser, fixtures):
    context = browser.new_context(viewport={"width": 1366, "height": 900})
    page = context.new_page()
    try:
        sign_in(page, fixtures["consignor_email"])
        page.goto(f"{BASE_URL}/freight")
        cards = page.locator('[data-test="freight-discovery-card"]')
        expect(cards.first.locator(f'a[href="/freight/{fixtures["contact_ulid"]}"]')).to_be_visible()
        expect(cards.first.get_by_text("New", exact=True)).to_be_visible()
        older_card = cards.filter(has=page.locator(f'a[href="/freight/{fixtures["cancel_ulid"]}"]'))
        expect(older_card.get_by_text("Posted 75 days ago", exact=True)).to_be_visible()

        page.goto(f"{BASE_URL}/my-freight")
        expect(page).to_have_url(re.compile(r"/my-freight"))
        contact = owner_row(page, fixtures["contact_ulid"])
        expect(contact).to_be_visible()
        expect(contact).to_contain_text("Posted")
        expect(contact).to_contain_text("Expires")
        expect(page.get_by_text("Pickup / closes", exact=True)).to_be_visible()
        assert page.locator('[data-slot="table-container"]').evaluate(
            "table => table.scrollWidth <= table.clientWidth + 2"
        ), "My Freight table introduces horizontal scrolling"
        expect(contact).not_to_contain_text("Browser Test Transporter")
        page.screenshot(path=str(EVIDENCE / "desktop-owner-before.png"), full_page=True)

        cancel = owner_row(page, fixtures["cancel_ulid"])
        menu_action(page, cancel, "Close listing")
        dialog = page.get_by_role("dialog")
        expect(dialog).to_contain_text("This does not confirm delivery")
        dialog.get_by_role("combobox").click()
        page.get_by_role("option", name="Cancelled / no longer needed").click()
        confirm_dialog(page, "Close listing")
        expect(owner_row(page, fixtures["cancel_ulid"])).to_contain_text("Cancelled")

        arrived = owner_row(page, fixtures["arrive_ulid"])
        menu_action(page, arrived, "Mark arrived")
        confirm_dialog(page, "Mark arrived")
        expect(owner_row(page, fixtures["arrive_ulid"])).to_contain_text("Arrived")

        # A previously cancelled freight must not offer arrival.
        cancelled = owner_row(page, fixtures["cancelled_ulid"])
        cancelled.locator('button[aria-label^="More actions for"]').click()
        expect(page.get_by_role("menuitem", name="Mark arrived")).to_have_count(0)
        page.keyboard.press("Escape")
        page.screenshot(path=str(EVIDENCE / "desktop-owner-after.png"), full_page=True)
        RESULTS["desktop_owner"] = "passed"
    except Exception:
        page.screenshot(path=str(EVIDENCE / "desktop-owner-failed.png"), full_page=True)
        raise
    finally:
        context.close()


def mobile_owner_cards(browser, fixtures):
    context = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True)
    page = context.new_page()
    try:
        sign_in(page, fixtures["consignor_email"])
        page.goto(f"{BASE_URL}/my-freight")
        cancelled = owner_card(page, fixtures["cancel_ulid"])
        expect(cancelled).to_be_visible()
        expect(cancelled).to_contain_text("Cancelled")
        expect(cancelled).to_contain_text("Posted")
        expect(owner_card(page, fixtures["arrive_ulid"])).to_contain_text("Arrived")
        expect(owner_card(page, fixtures["contact_ulid"])).to_contain_text("Expires")
        assert page.evaluate(
            "document.documentElement.scrollWidth <= window.innerWidth + 2"
        ), "My Freight cards introduce horizontal overflow at 390px"

        page.screenshot(path=str(EVIDENCE / "mobile-owner-cards.png"), full_page=True)
        RESULTS["mobile_owner"] = "passed"
    except Exception:
        page.screenshot(path=str(EVIDENCE / "mobile-owner-failed.png"), full_page=True)
        raise
    finally:
        context.close()


def transporter_contact_privacy(browser, fixtures):
    # Guests are sent to login. Even after signing in, a non-owner must not
    # receive unrevealed contact details in the Inertia payload.
    guest = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True)
    guest_page = guest.new_page()
    try:
        guest_page.goto(f"{BASE_URL}/freight/{fixtures['contact_ulid']}")
        expect(guest_page).to_have_url(re.compile(r"/login"))
        sign_in(guest_page, fixtures["transporter_email"])
        guest_page.goto(f"{BASE_URL}/freight/{fixtures['contact_ulid']}")
        assert_public_brand(guest_page)
        expect(guest_page.get_by_role("heading", name="Consignor", exact=True)).to_be_visible()
        expect(guest_page.get_by_role("heading", name="Route & pickup")).to_be_visible()
        expect(guest_page.get_by_role("heading", name="Cargo & truck")).to_be_visible()
        assert_freight_details_layout(guest_page)
        expect(
            guest_page.get_by_text(re.compile(r"400(?:\.0+)? quintal"))
        ).to_have_count(1)
        expect(guest_page.get_by_text("Tariff weight", exact=True)).to_have_count(0)
        expect(guest_page.get_by_text("Warehouse loading entrance")).to_be_visible()
        expect(guest_page.get_by_text("Receiver gate")).to_be_visible()

        notes_panel = guest_page.get_by_role("region", name="Pickup & delivery notes")
        map_button = notes_panel.get_by_role("button", name="Show route map")
        expect(map_button).to_be_visible()
        expect(guest_page.get_by_role("region", name="Expanded freight route map")).to_have_count(0)
        map_button.click()
        map_region = notes_panel.get_by_role("region", name="Expanded freight route map")
        expect(map_region).to_be_visible()
        expect(map_region.locator(".leaflet-container")).to_be_visible(timeout=20000)
        assert map_region.evaluate(
            "(node) => node.closest('section[aria-label]')?.getAttribute('aria-label') === 'Freight details'"
        ), "Route map must expand within the freight details page"
        expect(guest_page.get_by_role("dialog")).to_have_count(0)
        assert guest_page.evaluate(
            "document.documentElement.scrollWidth <= window.innerWidth + 2"
        ), "Expanded route map introduces horizontal overflow"
        guest_page.screenshot(path=str(EVIDENCE / "mobile-route-map-inline.png"), full_page=True)
        guest_page.get_by_role("button", name="Hide route map").click()
        expect(guest_page.get_by_role("region", name="Expanded freight route map")).to_have_count(0)
        assert fixtures["consignor_phone"] not in guest_page.content()
        assert fixtures["consignor_secondary_phone"] not in guest_page.content()
        assert fixtures["consignor_whatsapp"] not in guest_page.content()
        assert fixtures["consignor_secondary_whatsapp"] not in guest_page.content()
        assert fixtures["consignor_email"] not in guest_page.content()
        RESULTS["guest_privacy"] = "passed"
    finally:
        guest.close()

    context = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True)
    page = context.new_page()
    try:
        sign_in(page, fixtures["transporter_email"])
        page.goto(f"{BASE_URL}/freight")
        assert_public_brand(page)
        assert_compact_discovery_card(page, fixtures)
        assert_location_autocomplete(page)
        page.screenshot(path=str(EVIDENCE / "mobile-transporter-discovery.png"), full_page=True)

        page.goto(f"{BASE_URL}/freight/{fixtures['contact_ulid']}")
        expect(page.get_by_role("heading", name="Consignor", exact=True)).to_be_visible()
        assert fixtures["consignor_phone"] not in page.content()
        assert fixtures["consignor_secondary_phone"] not in page.content()
        assert fixtures["consignor_whatsapp"] not in page.content()
        assert fixtures["consignor_email"] not in page.content()
        expect(page.get_by_role("button", name="Reveal contact").first).to_be_visible()

        page.get_by_role("button", name="Reveal contact").first.click()
        dialog = page.get_by_role("dialog")
        expect(dialog).to_contain_text("consignor")
        dialog.get_by_role("button", name="Reveal contact").click()
        expect(page.locator('a[href^="tel:"]').first).to_be_visible(timeout=20000)
        expect(page.get_by_role("group", name="Shared contact details").get_by_role("heading")).to_have_text(
            ["Phone", "WhatsApp", "Email"]
        )
        assert fixtures["consignor_phone"] in page.content()
        expect(page.locator('a[href="tel:+251900111222"]')).to_have_count(1)
        expect(page.locator('a[href="tel:+251900222333"]')).to_have_count(1)
        expect(page.locator('a[href="https://wa.me/251900444555"]')).to_have_count(1)
        expect(page.locator('a[href="https://wa.me/251911777888"]')).to_have_count(1)
        expect(page.locator('a[href="mailto:consignor-browser@numan.invalid"]')).to_have_count(1)
        expect(page.get_by_role("button", name="Copy phone +251900111222")).to_be_visible()

        context.grant_permissions(["clipboard-read", "clipboard-write"])
        page.get_by_role("button", name="Copy phone +251900111222").click()
        assert page.evaluate("navigator.clipboard.readText()") == "+251900111222"
        assert page.evaluate(
            "document.documentElement.scrollWidth <= window.innerWidth + 2"
        ), "Revealed contact actions introduce horizontal overflow at 390px"
        page.screenshot(path=str(EVIDENCE / "mobile-after-reveal.png"), full_page=True)
        RESULTS["transporter_reveal"] = "passed"
    except Exception:
        page.screenshot(path=str(EVIDENCE / "mobile-transporter-failed.png"), full_page=True)
        raise
    finally:
        context.close()

    desktop = browser.new_context(viewport={"width": 1280, "height": 900})
    page = desktop.new_page()
    try:
        sign_in(page, fixtures["transporter_email"])
        page.goto(f"{BASE_URL}/freight")
        assert_compact_discovery_card(page, fixtures)
        page.screenshot(path=str(EVIDENCE / "desktop-transporter-discovery.png"), full_page=True)
        page.goto(f"{BASE_URL}/freight/{fixtures['contact_ulid']}")
        assert_freight_details_layout(page, side_by_side=True)
        expect(page.locator('a[href="https://wa.me/251911777888"]')).to_be_visible()
        expect(page.locator('a[href="tel:+251900111222"]')).to_be_visible()
        assert page.evaluate(
            "document.documentElement.scrollWidth <= window.innerWidth + 2"
        ), "Desktop contact actions introduce horizontal overflow"
        page.screenshot(path=str(EVIDENCE / "desktop-after-reveal.png"), full_page=True)
        RESULTS["desktop_contacts"] = "passed"
    except Exception:
        page.screenshot(path=str(EVIDENCE / "desktop-contacts-failed.png"), full_page=True)
        raise
    finally:
        desktop.close()


def main():
    if not PASSWORD or not FIXTURES.is_file():
        raise RuntimeError("Missing isolated browser fixture or synthetic password")

    EVIDENCE.mkdir(parents=True, exist_ok=True)
    fixtures = json.loads(FIXTURES.read_text(encoding="utf-8"))
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True)
            try:
                desktop_owner_flow(browser, fixtures)
                mobile_owner_cards(browser, fixtures)
                transporter_contact_privacy(browser, fixtures)
            finally:
                browser.close()
    except Exception as exc:
        RESULTS["failure"] = type(exc).__name__
        raise
    finally:
        (EVIDENCE / "report.json").write_text(
            json.dumps(RESULTS, indent=2) + "\n", encoding="utf-8"
        )
    print("Synthetic Chromium freight acceptance:", RESULTS)


if __name__ == "__main__":
    sys.exit(main() or 0)
