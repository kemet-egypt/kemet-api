# Builds docs/AR-WALKTHROUGH.pdf from docs/AR-WALKTHROUGH.md.
#
# The document is Arabic with Latin identifiers inside the sentences, and the two renderers we
# have both mishandle that mix by default:
#   - HTML through LibreOffice reorders a comma that follows a Latin word to the start of the
#     next line, and ignores any attempt to keep a code run on one line;
#   - a plain ODT keeps the paragraph direction right but puts the brackets of "store()" on the
#     wrong side, so the call reads "()store".
# So: build an ODT from a right-to-left reference style, and wrap every inline code run in the
# Unicode isolate marks (U+2066 ... U+2069) before conversion. Isolates are what stop the
# brackets from being pulled out of the Latin run.
#
# Run: python3 tools/make_walkthrough_pdf.py     (needs pandoc and soffice)
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
MD = ROOT / "docs" / "AR-WALKTHROUGH.md"
OUT = ROOT / "docs" / "AR-WALKTHROUGH.pdf"
LRI, PDI = "\u2066", "\u2069"


def isolate_inline_code(markdown: str) -> str:
    """Put every inline `code` span in its own direction."""
    out, fenced = [], False
    for line in markdown.splitlines(keepends=True):
        if line.lstrip().startswith("```"):
            fenced = not fenced
            out.append(line)
            continue
        if fenced:
            out.append(line)
            continue
        out.append(re.sub(r"`([^`]+)`", _span, line))
    return "".join(out)


OWN_LINE = 999      # keep code inline: isolates make it safe, and a split sentence orphans its punctuation


def _span(match: re.Match) -> str:
    """Short code stays in the sentence; long code becomes its own block.

    A long run inside an Arabic line is where the renderer starts losing characters at the
    line break, so anything with a path, a call or more than a couple of words is lifted out.
    """
    text = match.group(1)
    if len(text) > OWN_LINE:
        return f"\n\n```\n{text}\n```\n\n"
    return f"`{LRI}{text}{PDI}`\u200f"


def rtl_reference_odt(workdir: Path) -> Path:
    """pandoc's default reference document, with every paragraph style set right to left."""
    ref = workdir / "ref.odt"
    with ref.open("wb") as fh:
        subprocess.run(["pandoc", "--print-default-data-file", "reference.odt"], stdout=fh, check=True)
    unzip = workdir / "ref"
    with zipfile.ZipFile(ref) as z:
        z.extractall(unzip)
    styles = unzip / "styles.xml"
    xml = styles.read_text(encoding="utf-8")

    def add_rtl(match: re.Match) -> str:
        attrs = match.group(1)
        extra = ""
        if "writing-mode" not in attrs:
            extra += ' style:writing-mode="rl-tb"'
        if "text-align" not in attrs:      # never add it twice: duplicate attributes make the file invalid
            extra += ' fo:text-align="end"'
        return f"<style:paragraph-properties{attrs}{extra}/>"

    xml = re.sub(r"<style:paragraph-properties([^>]*?)/>", add_rtl, xml)
    xml = xml.replace('<style:font-name="Liberation Serif"', '<style:font-name="Noto Sans Arabic"')
    xml = xml.replace('fo:font-size="10pt"', 'fo:font-size="11.5pt"')
    styles.write_text(xml, encoding="utf-8")

    # An ODT must start with "mimetype", stored without compression, or LibreOffice refuses it.
    out = workdir / "ref-rtl.odt"
    with zipfile.ZipFile(out, "w") as z:
        z.write(unzip / "mimetype", "mimetype", compress_type=zipfile.ZIP_STORED)
        for path in sorted(unzip.rglob("*")):
            if path.is_file() and path.name != "mimetype":
                z.write(path, path.relative_to(unzip), compress_type=zipfile.ZIP_DEFLATED)
    return out


def main() -> int:
    with tempfile.TemporaryDirectory() as tmp:
        work = Path(tmp)
        source = work / "walk.md"
        source.write_text(isolate_inline_code(MD.read_text(encoding="utf-8")), encoding="utf-8")
        ref = rtl_reference_odt(work)
        odt = work / "walk.odt"
        subprocess.run(["pandoc", str(source), "-f", "markdown", "-t", "odt",
                        f"--reference-doc={ref}", "-o", str(odt)], check=True)
        subprocess.run(["soffice", "--headless", "--convert-to", "pdf", "--outdir", str(work), str(odt)],
                       check=True, capture_output=True)
        built = work / "walk.pdf"
        if not built.exists():
            print("soffice produced no pdf", file=sys.stderr)
            return 1
        shutil.copyfile(built, OUT)
    print("wrote", OUT, OUT.stat().st_size, "bytes")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
