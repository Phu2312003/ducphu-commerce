import { spawnSync } from 'node:child_process'

// GHSA-qwww-vcr4-c8h2 affects React Router's unstable RSC APIs. This SPA uses
// createBrowserRouter in Data Mode and does not import any unstable RSC API.
// React Router 8.3.0 fixes the advisory but requires React >=19.2.7 and
// Node >=22.22, so that breaking migration is tracked separately.
const ALLOWED_ADVISORIES = new Set(['react-router:GHSA-qwww-vcr4-c8h2'])

const npmCli = process.env.npm_execpath
if (!npmCli) {
  console.error('Unable to locate npm CLI. Run this check through "npm run audit".')
  process.exit(1)
}

const result = spawnSync(process.execPath, [npmCli, 'audit', '--omit=dev', '--json'], {
  encoding: 'utf8',
})

let report
try {
  report = JSON.parse(result.stdout)
} catch {
  console.error('npm audit did not return valid JSON.')
  if (result.stderr) console.error(result.stderr.trim())
  process.exit(1)
}

const unexpected = []
const allowed = []

for (const [packageName, vulnerability] of Object.entries(report.vulnerabilities ?? {})) {
  for (const cause of vulnerability.via ?? []) {
    if (typeof cause === 'string') {
      unexpected.push(`${packageName}:transitive:${cause}`)
      continue
    }

    const advisoryId = cause.url?.split('/').at(-1)
    const key = `${packageName}:${advisoryId ?? cause.source}`
    if (ALLOWED_ADVISORIES.has(key)) {
      allowed.push(key)
    } else {
      unexpected.push(key)
    }
  }
}

if (unexpected.length > 0) {
  console.error(`Production audit failed with unexpected advisories:\n- ${unexpected.join('\n- ')}`)
  process.exit(1)
}

if (allowed.length > 0) {
  console.log(
    `Production audit passed with reviewed Data Mode exception:\n- ${[...new Set(allowed)].join('\n- ')}`
  )
} else {
  console.log('Production audit passed with no known vulnerabilities.')
}
