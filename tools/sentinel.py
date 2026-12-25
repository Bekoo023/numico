"""Summarize selected PHPUnit regression tests without copying output or personal data."""
import json
import os
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

CHECKS = [
    ("AdministrationTest", "other_accounts_cannot_read_edit_extract_or_download_receipts", "Bonnen van andere klanten", "Controleer de eigenaar bij elke bewerking en download."),
    ("AdministrationTest", "export_contains_only_owned_confirmed_receipts_in_period", "Export per klant", "Beperk de export tot bevestigde bonnen van de ingelogde klant in de gekozen periode."),
    ("AdministrationTest", "routes_require_authentication", "Inloggen verplicht", "Controleer de authenticatie op de administratieroutes."),
    ("AdministrationTest", "upload_is_private_deduplicated_and_rejects_unsupported_files", "Privéopslag en uploads", "Controleer bestandstype, dubbele uploads en privéopslag."),
    ("AuthTest", "login_is_rate_limited", "Limiet op inlogpogingen", "Controleer de ingestelde limiet en de testcache."),
    ("AuthTest", "logout_revokes_the_token", "Uitloggen", "Controleer of uitloggen het actieve token intrekt."),
    ("AuthTest", "forgot_password_does_not_reveal_whether_an_account_exists", "Privacy bij wachtwoordherstel", "Geef voor bestaande en onbekende accounts dezelfde reactie."),
    ("AuthTest", "password_reset_changes_password_revokes_tokens_and_verifies_email", "Wachtwoord wijzigen", "Controleer het nieuwe wachtwoord, de e-mailstatus en het intrekken van tokens."),
]

def report(path):
    try:
        cases = list(ET.parse(path).iter("testcase"))
    except (OSError, ET.ParseError):
        cases = []
    rows = []
    for suite, suffix, title, advice in CHECKS:
        name = "test_" + suffix
        matches = [c for c in cases if c.get("name") == name and
                   (c.get("class") == "Tests\\Feature\\" + suite or
                    c.get("classname") == "Tests.Feature." + suite)]
        state = "Onbekend"
        if len(matches) == 1:
            case = matches[0]
            if case.find("failure") is not None:
                state = "Mislukt"
            elif case.find("error") is not None:
                state = "Testfout"
            elif not len(case) and case.get("status", "passed") in ("passed", "run") and int(case.get("assertions","0") or 0)>0:
                state = "Geslaagd"
        rows.append(dict(title=title, state=state, source=f"backend/tests/Feature/{suite}.php", test=name, advice=advice))
    return rows

if __name__ == "__main__":
    rows = report(sys.argv[1])
    sha = os.getenv("GITHUB_SHA","")
    sha = sha if re.fullmatch("[0-9a-f]{40}",sha) else "lokaal"
    Path("sentinel.json").write_text(json.dumps(dict(version=1,commit=sha,checks=rows)),encoding="utf-8")
    lines = ["## ONYX Sentinel", "Numico · " + sha[:10], "", "Alleen de geselecteerde regressietests. Een mislukte test vraagt om nader onderzoek.", ""]
    for row in rows:
        lines.append("- **{state}** · {title}".format(**row))
        if row["state"] != "Geslaagd":
            lines.append("  - `{source}` · `{test}`".format(**row))
            lines.append("  - " + (row["advice"] if row["state"]=="Mislukt" else "Controleer de testuitvoer, de testnaam en de testomgeving."))
    summary = "\n".join(lines)+"\n"
    print(summary)
    if os.getenv("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"],"a",encoding="utf-8") as out:
            out.write(summary)
    sys.exit(int(any(r["state"]!="Geslaagd" for r in rows)))
