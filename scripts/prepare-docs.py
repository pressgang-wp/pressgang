"""Prepare the repository's documentation for Zensical and GitHub Pages."""

import argparse
import json
import posixpath
import re
import shutil
from pathlib import Path
from tempfile import TemporaryDirectory


ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / "docs"
BUILD = ROOT / "build"
FENCE = re.compile(r"^\s*(`{3,}|~{3,})(.*)$")
DIRECTIVE = re.compile(r"^{% (\w+)(.*?) %}$")
LINK = re.compile(r"(\]\()([A-Za-z0-9_-]+\.md)(?=[#)])")
NAV_LINK = re.compile(r"^(\s*)\* \[(.+)\]\(([A-Z-]+\.md)\)$")
HINT_TYPES = {"info": "info", "success": "tip", "warning": "warning", "danger": "danger"}


def navigation(paths):
    """Read the sidebar and retain GitBook's public group paths."""
    sidebar = []
    group = sidebar
    section_slug = None
    previous = None
    subsections = None
    for line in (SOURCE / "SUMMARY.md").read_text().splitlines():
        if line.startswith("## "):
            section = line[3:]
            group = []
            sidebar.append({section: group})
            section_slug = section.lower()
            previous = None
            subsections = None
        match = NAV_LINK.fullmatch(line)
        if not match:
            continue
        indent, title, filename = match.groups()
        slug = filename.lower()
        if filename == "README.md":
            paths[filename] = "index.md"
        elif indent:
            if previous is None:
                raise ValueError(f"Missing the parent of {filename} in SUMMARY.md")
            parent_title, parent_page = previous
            if subsections is None:
                subsections = [{"Overview": parent_page}]
                group[-1] = {parent_title: subsections}
            paths[filename] = f"{posixpath.splitext(parent_page)[0]}/{slug}"
            subsections.append({title: paths[filename]})
            continue
        else:
            paths[filename] = f"{section_slug}/{slug}" if section_slug else slug
        group.append({title: paths[filename]})
        previous = (title, paths[filename])
        subsections = None
    paths["HOME.md"] = "index.md"
    return sidebar


def convert_markdown(source, destination, paths):
    """Render publishing directives while preserving fenced code verbatim."""
    output = []
    indent = 0
    fence = None
    code_title = ""
    def relative_link(match):
        original = match[2]
        target = paths.get(original, original.lower())
        return match[1] + posixpath.relpath(target, posixpath.dirname(destination) or ".")

    for line in source.splitlines():
        match = FENCE.match(line)
        if fence:
            output.append(" " * indent + line)
            if match and match[1].startswith(fence) and not match[2].strip():
                fence = None
            continue
        if match:
            fence = match[1]
            output.append(" " * indent + line + code_title)
            code_title = ""
            continue

        directive = DIRECTIVE.fullmatch(line)
        if directive:
            tag, attributes = directive.groups()
            if tag in {"hint", "tab", "code"}:
                value = re.search(r'="([^"]+)"', attributes)[1]
                if tag == "code":
                    code_title = f" title={json.dumps(value, ensure_ascii=False)}"
                    if 'lineNumbers="true"' in attributes:
                        code_title += ' linenums="1"'
                    continue
                marker = '=== ' + json.dumps(value, ensure_ascii=False) if tag == "tab" else (
                    f'!!! {HINT_TYPES[value]} ""'
                )
                output.extend(["", " " * indent + marker, ""])
                indent += 4
                continue
            if tag in {"endhint", "endtab"}:
                indent -= 4
            if tag in {"tabs", "endtabs", "stepper", "endstepper", "step", "endstep", "endcode",
                       "endhint", "endtab"}:
                output.append("")
                continue
            raise ValueError(f"{destination}: unrecognised publishing directive {line}")

        line = LINK.sub(relative_link, line)
        output.append(" " * indent + line if line else "")
    if fence or indent or code_title:
        raise ValueError(f"{destination}: unclosed fence or publishing directive")
    return "\n".join(output).rstrip() + "\n"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--site-url", default="https://docs.pressgang.dev/")
    args = parser.parse_args()

    paths = {}
    nav = navigation(paths)
    BUILD.mkdir(exist_ok=True)
    with TemporaryDirectory(dir=BUILD) as temporary:
        staging = Path(temporary) / "source"
        staging.mkdir()
        for page in sorted(SOURCE.glob("*.md")):
            if page.name in {"README.md", "SUMMARY.md"}:
                continue
            destination = paths.get(page.name, page.name.lower())
            target = staging / destination
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_text(convert_markdown(page.read_text(), destination, paths))

        source = BUILD / "docs-source"
        if source.exists():
            shutil.rmtree(source)
        staging.rename(source)

    config = (ROOT / "zensical.toml").read_text()
    (BUILD / "zensical.toml").write_text(
        config.replace(
            "[project]\n",
            f"[project]\nsite_url = {json.dumps(args.site_url)}\nnav = {toml_nav(nav)}\n",
            1,
        )
    )


def toml_nav(items):
    entries = []
    for item in items:
        (title, target), = item.items()
        value = toml_nav(target) if isinstance(target, list) else json.dumps(target)
        entries.append(f"{{ {json.dumps(title, ensure_ascii=False)} = {value} }}")
    return "[" + ", ".join(entries) + "]"


if __name__ == "__main__":
    main()
