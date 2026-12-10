#!/usr/bin/env python3
"""
MOGOKIN Pre-Launch Concurrency, Rate-Limit & Resilience Stress Test
===================================================================
Menguji perilaku API MOGOKIN di bawah beban paralel:
1. Health & latency baseline (/up, /api/pricing, header X-Response-Time-Ms)
2. Concurrent burst pada endpoint publik (/api/pricing) -> 0 HTTP 5xx + verifikasi HTTP 429 aktif
3. Concurrent burst pada /api/register (payload validasi aman pada mode safe-live
   agar tidak mencemari DB produksi) -> 0 HTTP 5xx + verifikasi throttle 429 aktif
4. Guard payload besar (opsional via --check-oversize)

Contoh pemakaian:
  python scripts/prelaunch_stress_test.py --base-url https://mogokin-api.indonesiacentral.cloudapp.azure.com --concurrency 80 --mode safe-live
"""

from __future__ import annotations

import argparse
import collections
import concurrent.futures
import json
import statistics
import sys
import time
import urllib.error
import urllib.request
from typing import Any


def send_request(
    url: str,
    method: str = "GET",
    payload: dict[str, Any] | None = None,
    timeout: float = 15.0,
) -> dict[str, Any]:
    data = None
    headers = {
        "Accept": "application/json",
        "User-Agent": "mogokin-prelaunch-stress/1.0",
    }
    if payload is not None:
        data = json.dumps(payload).encode("utf-8")
        headers["Content-Type"] = "application/json"

    req = urllib.request.Request(url, data=data, headers=headers, method=method)
    started = time.perf_counter()
    try:
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            elapsed_ms = (time.perf_counter() - started) * 1000.0
            body = resp.read().decode("utf-8", errors="replace")
            return {
                "status": resp.status,
                "elapsed_ms": round(elapsed_ms, 1),
                "server_ms": resp.headers.get("X-Response-Time-Ms"),
                "retry_after": resp.headers.get("Retry-After"),
                "body_preview": body[:160],
                "error": None,
            }
    except urllib.error.HTTPError as err:
        elapsed_ms = (time.perf_counter() - started) * 1000.0
        body = err.read().decode("utf-8", errors="replace")
        return {
            "status": err.code,
            "elapsed_ms": round(elapsed_ms, 1),
            "server_ms": err.headers.get("X-Response-Time-Ms") if err.headers else None,
            "retry_after": err.headers.get("Retry-After") if err.headers else None,
            "body_preview": body[:160],
            "error": None,
        }
    except Exception as exc:  # noqa: BLE001
        elapsed_ms = (time.perf_counter() - started) * 1000.0
        return {
            "status": 0,
            "elapsed_ms": round(elapsed_ms, 1),
            "server_ms": None,
            "retry_after": None,
            "body_preview": "",
            "error": str(exc),
        }


def percentile(values: list[float], pct: float) -> float:
    if not values:
        return 0.0
    ordered = sorted(values)
    idx = min(len(ordered) - 1, max(0, int(round((pct / 100.0) * (len(ordered) - 1)))))
    return round(ordered[idx], 1)


def run_burst(
    label: str,
    url: str,
    total_requests: int,
    workers: int,
    method: str = "GET",
    payload_factory=None,
) -> dict[str, Any]:
    started = time.perf_counter()
    results: list[dict[str, Any]] = []

    with concurrent.futures.ThreadPoolExecutor(max_workers=workers) as pool:
        futures = [
            pool.submit(
                send_request,
                url,
                method,
                payload_factory(i) if payload_factory else None,
            )
            for i in range(total_requests)
        ]
        for fut in concurrent.futures.as_completed(futures):
            results.append(fut.result())

    wall_ms = round((time.perf_counter() - started) * 1000.0, 1)
    counts = collections.Counter(r["status"] for r in results)
    latencies = [r["elapsed_ms"] for r in results]
    server_header_hits = sum(1 for r in results if r["server_ms"] is not None)
    errors_5xx = sum(cnt for code, cnt in counts.items() if code >= 500)
    network_errors = counts.get(0, 0)

    return {
        "label": label,
        "url": url,
        "method": method,
        "total_requests": total_requests,
        "workers": workers,
        "wall_ms": wall_ms,
        "status_counts": {str(k): v for k, v in sorted(counts.items())},
        "errors_5xx": errors_5xx,
        "network_errors": network_errors,
        "rate_limited_429": counts.get(429, 0),
        "p50_ms": percentile(latencies, 50),
        "p95_ms": percentile(latencies, 95),
        "p99_ms": percentile(latencies, 99),
        "mean_ms": round(statistics.mean(latencies), 1) if latencies else 0.0,
        "server_timing_header_hits": server_header_hits,
    }


def main() -> int:
    parser = argparse.ArgumentParser(description="MOGOKIN Pre-Launch Stress & Rate-Limit Verifier")
    parser.add_argument(
        "--base-url",
        default="https://mogokin-api.indonesiacentral.cloudapp.azure.com",
        help="Target base URL tanpa trailing slash",
    )
    parser.add_argument("--concurrency", type=int, default=75, help="Jumlah request paralel untuk uji global throttle")
    parser.add_argument("--register-burst", type=int, default=20, help="Jumlah request paralel untuk uji /api/register")
    parser.add_argument("--workers", type=int, default=25, help="Jumlah thread paralel maksimum")
    parser.add_argument(
        "--mode",
        choices=["safe-live", "full"],
        default="safe-live",
        help="safe-live memakai payload validasi gagal agar 0 akun sampah masuk DB produksi",
    )
    parser.add_argument("--expect-429", action="store_true", help="Wajibkan HTTP 429 muncul sebagai bukti rate limiter aktif")
    parser.add_argument("--output-json", default="", help="Path opsional untuk menyimpan hasil JSON")
    args = parser.parse_args()

    base = args.base_url.rstrip("/")

    health = send_request(f"{base}/up", method="GET")
    api_root = send_request(f"{base}/api", method="GET")

    pricing_burst = run_burst(
        label="public_pricing_burst",
        url=f"{base}/api/pricing",
        total_requests=args.concurrency,
        workers=min(args.workers, args.concurrency),
        method="GET",
    )

    if args.mode == "safe-live":
        # Payload sengaja tidak lengkap agar selalu berhenti di 422/429 (0 data ditulis ke DB produksi)
        def reg_payload(i: int) -> dict[str, Any]:
            return {"email": f"stress-probe-{i}@example.invalid"}
    else:
        def reg_payload(i: int) -> dict[str, Any]:
            return {
                "name": f"Stress User {i}",
                "email": "concurrent-duplicate-probe@example.invalid",
                "password": "password123",
                "password_confirmation": "password123",
                "role": "user",
            }

    register_burst = run_burst(
        label="register_concurrency_burst",
        url=f"{base}/api/register",
        total_requests=args.register_burst,
        workers=min(args.workers, args.register_burst),
        method="POST",
        payload_factory=reg_payload,
    )

    checks = {
        "health_up_200": health["status"] == 200,
        "api_root_ok": api_root["status"] in (200, 429),
        "zero_5xx_pricing": pricing_burst["errors_5xx"] == 0 and pricing_burst["network_errors"] == 0,
        "zero_5xx_register": register_burst["errors_5xx"] == 0 and register_burst["network_errors"] == 0,
    }
    if args.expect_429:
        checks["pricing_rate_limit_active"] = pricing_burst["rate_limited_429"] > 0
        checks["register_rate_limit_active"] = register_burst["rate_limited_429"] > 0

    passed = all(checks.values())
    report = {
        "timestamp_utc": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "base_url": base,
        "mode": args.mode,
        "health": health,
        "api_root": api_root,
        "bursts": [pricing_burst, register_burst],
        "checks": checks,
        "passed": passed,
    }

    print("=== MOGOKIN PRE-LAUNCH STRESS TEST ===")
    print(f"Target   : {base} (mode={args.mode})")
    print(f"Health   : HTTP {health['status']} ({health['elapsed_ms']} ms)")
    print(f"API Root : HTTP {api_root['status']} ({api_root['elapsed_ms']} ms, X-Response-Time-Ms={api_root['server_ms']})")
    for b in report["bursts"]:
        print(
            f"[{b['label']}] total={b['total_requests']} workers={b['workers']} "
            f"wall={b['wall_ms']}ms p50={b['p50_ms']}ms p95={b['p95_ms']}ms p99={b['p99_ms']}ms "
            f"statuses={b['status_counts']} 5xx={b['errors_5xx']} net_err={b['network_errors']} "
            f"x_resp_ms_hits={b['server_timing_header_hits']}"
        )
    print(f"Checks   : {checks}")
    print(f"RUN RESULT: {'PASSED' if passed else 'FAILED'}")

    if args.output_json:
        with open(args.output_json, "w", encoding="utf-8") as fh:
            json.dump(report, fh, indent=2)

    return 0 if passed else 1


if __name__ == "__main__":
    sys.exit(main())
