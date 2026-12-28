#!/usr/bin/env python3
"""Fetch public provider status feeds and write a cached docs/status.json."""

from __future__ import annotations

import datetime as dt
import json
import os
import sys
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "docs" / "status.json"
USER_AGENT = "BC-External-Service-Status-Monitor/1.0"
TIMEOUT_SECONDS = 15

SERVICES = [
    {
        "id": "microsoft365",
        "name": "Microsoft 365",
        "url": "https://status.cloud.microsoft/m365/",
        "feed": "https://status.cloud.microsoft/api/feed/mac",
        "kind": "rss",
    },
    {
        "id": "brightspace",
        "name": "CUNY Brightspace (D2L)",
        "url": "https://status.d2l.com",
        "feed": "https://status.d2l.com/api/v2/summary.json",
        "kind": "statuspage",
    },
    {
        "id": "dropbox",
        "name": "Dropbox",
        "url": "https://status.dropbox.com",
        "feed": "https://status.dropbox.com/api/v2/summary.json",
        "kind": "statuspage",
    },
    {
        "id": "zoom",
        "name": "Zoom",
        "url": "https://www.zoomstatus.com",
        "feed": "https://www.zoomstatus.com/api/v2/summary.json",
        "kind": "statuspage",
    },
    {
        "id": "handshake",
        "name": "Handshake",
        "url": "https://status.joinhandshake.com",
        "feed": "https://status.joinhandshake.com/api/v2/summary.json",
        "kind": "statuspage",
    },
    {
        "id": "campusgroups",
        "name": "CampusGroups",
        "url": "https://campusgroups.statuspage.io",
        "feed": "https://campusgroups.statuspage.io/api/v2/summary.json",
        "kind": "statuspage",
    },
    {
        "id": "servicenow",
        "name": "ServiceNow",
        "url": "https://status.service-now.com",
        "feed": "https://status.service-now.com/api/v2/summary.json",
        "kind": "statuspage",
    },
]


def now_iso() -> str:
    return dt.datetime.now(dt.timezone.utc).isoformat(timespec="seconds")


def status_info(raw: str) -> dict[str, str]:
    value = (raw or "").strip().lower()
    if value in {"operational", "available", "serviceoperational", "none", "up", "ok"}:
        return {"label": "Operational", "class": "good"}
    if value in {"under_maintenance", "maintenance", "scheduled_maintenance"}:
        return {"label": "Maintenance", "class": "maintenance"}
    if value in {"major_outage", "critical", "serviceinterruption", "down"}:
        return {"label": "Major outage", "class": "bad"}
    if value in {"partial_outage", "degraded_performance", "minor", "service_degradation", "restoringservice"}:
        return {"label": "Degraded performance", "class": "warn"}
    return {"label": "Status unavailable", "class": "unknown"}


def fetch(url: str) -> bytes:
    request = urllib.request.Request(
        url,
        headers={
            "User-Agent": USER_AGENT,
            "Accept": "application/json, application/rss+xml, application/xml, text/xml, */*",
        },
        method="GET",
    )
    with urllib.request.urlopen(request, timeout=TIMEOUT_SECONDS) as response:
        if not 200 <= response.status < 300:
            raise RuntimeError(f"HTTP {response.status}")
        return response.read()


def parse_rss(raw: bytes) -> dict[str, Any]:
    root = ET.fromstring(raw)
    items: list[dict[str, str]] = []
    for item in root.findall("./channel/item")[:4]:
        title = (item.findtext("title") or "Microsoft 365 update").strip()
        description = item.findtext("description") or ""
        # Keep this as plain text; the dashboard renders it with textContent.
        try:
            description = "".join(ET.fromstring(f"<root>{description}</root>").itertext())
        except ET.ParseError:
            description = description.replace("<", " ").replace(">", " ")
        items.append({"name": title, "description": " ".join(description.split())})

    return {
        "overall": {
            "label": "Updates reported — review details" if items else "No feed items / status not confirmed",
            "class": "warn" if items else "unknown",
        },
        "components": [],
        "incidents": items,
        "note": (
            "This public feed is not a complete tenant-level Microsoft 365 health dashboard. "
            "An empty feed does not confirm that every service is operational."
        ),
    }


def parse_statuspage(raw: bytes) -> dict[str, Any]:
    data = json.loads(raw.decode("utf-8"))
    if not isinstance(data, dict):
        raise ValueError("Invalid JSON response")

    components = []
    for component in data.get("components", []):
        if not isinstance(component, dict) or component.get("group"):
            continue
        components.append({
            "name": str(component.get("name") or "Unnamed component"),
            "status": status_info(str(component.get("status") or "unknown")),
        })

    incidents = []
    for incident in data.get("incidents", [])[:4]:
        if not isinstance(incident, dict):
            continue
        status = str(incident.get("status") or "")
        impact = str(incident.get("impact") or "")
        description = status + (f" · Impact: {impact}" if impact else "")
        incidents.append({
            "name": str(incident.get("name") or "Incident"),
            "description": description,
        })

    return {
        "overall": status_info(str((data.get("status") or {}).get("indicator") or "unknown")),
        "components": components,
        "incidents": incidents,
        "note": (
            "The feed returned no component or incident details."
            if not components and not incidents else ""
        ),
    }


def load_previous() -> dict[str, Any]:
    try:
        parsed = json.loads(OUTPUT.read_text(encoding="utf-8"))
        return parsed if isinstance(parsed, dict) else {}
    except (OSError, json.JSONDecodeError):
        return {}


def main() -> int:
    previous = load_previous()
    previous_services = {
        item.get("id"): item
        for item in previous.get("services", [])
        if isinstance(item, dict) and item.get("id")
    }

    results = []
    failures = 0

    for service in SERVICES:
        old = previous_services.get(service["id"], {})
        checked_at = now_iso()
        result: dict[str, Any]

        try:
            body = fetch(service["feed"])
            parsed = parse_rss(body) if service["kind"] == "rss" else parse_statuspage(body)
            result = {
                **parsed,
                "error": "",
                "fetch_state": "fresh",
                "checked_at": checked_at,
                "last_successful_check": checked_at,
            }
        except (urllib.error.URLError, TimeoutError, OSError, ValueError, ET.ParseError, RuntimeError) as exc:
            failures += 1
            # Preserve the last known status rather than falsely reporting an outage.
            result = {
                "overall": old.get("overall", status_info("unknown")),
                "components": old.get("components", []),
                "incidents": old.get("incidents", []),
                "note": old.get("note", ""),
                "error": str(exc)[:300],
                "fetch_state": "stale" if old.get("last_successful_check") else "unavailable",
                "checked_at": checked_at,
                "last_successful_check": old.get("last_successful_check", ""),
            }

        results.append({
            "id": service["id"],
            "name": service["name"],
            "url": service["url"],
            "result": result,
        })

    document = {
        "schema_version": 1,
        "generated_at": now_iso(),
        "refresh_interval_minutes": 5,
        "services": results,
        "summary": {
            "provider_count": len(results),
            "fetch_failures": failures,
        },
        "disclaimer": (
            "Public provider status information only. This does not represent "
            "Brooklyn College tenant-specific or account-specific service health."
        ),
    }

    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    OUTPUT.write_text(json.dumps(document, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"Wrote {OUTPUT}; {len(results) - failures}/{len(results)} feeds refreshed successfully.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
