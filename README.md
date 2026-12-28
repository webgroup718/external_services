# Brooklyn College External Service Status Monitor

This project checks the seven public provider feeds outside the Brooklyn College network, stores the latest results in `docs/status.json`, and publishes that JSON through GitHub Pages.

## Included providers

- Microsoft 365 public RSS feed
- CUNY Brightspace (D2L) Statuspage API
- Dropbox Statuspage API
- Zoom Statuspage API
- Handshake Statuspage API
- CampusGroups Statuspage API
- ServiceNow Statuspage API

## 1. Create the public repository

1. Sign in to GitHub.
2. Create a **Public** repository, for example `bc-external-status`.
3. Do not initialize it with a README, license, or `.gitignore` (or merge carefully if you do).
4. Upload the contents of this project, keeping the folder structure intact.
5. Use `main` as the default branch.

## 2. Enable GitHub Pages

In the repository:

1. Open **Settings → Pages**.
2. Under **Build and deployment → Source**, select **GitHub Actions**.
3. Save if prompted.

The workflow has the permissions required to publish the Pages artifact.

## 3. Enable Actions write permissions

Open **Settings → Actions → General**.

Under **Workflow permissions**, choose **Read and write permissions**, then save.

This is needed because the workflow commits the refreshed `docs/status.json` back to the repository so that a later run can preserve the last successful result for a provider whose feed temporarily fails.

If organization policy prohibits write permissions, the workflow will need a different persistence mechanism and this starter configuration will not work as written.

## 4. Run the first check

1. Open the **Actions** tab.
2. Select **Refresh external service status**.
3. Select **Run workflow** and run it on `main`.
4. Wait for the run to finish successfully.
5. Open **Settings → Pages** and copy the published site URL.

The JSON URL will be:

`https://YOUR-GITHUB-USERNAME.github.io/YOUR-REPOSITORY/status.json`

For a repository named `bc-external-status`, the path is `/bc-external-status/status.json`.

The first run can take a minute or two. If one provider fails, that provider is marked unavailable; a failed fetch is not interpreted as an outage. Later failures retain its last successful status and mark the data stale.

## 5. Configure the Brooklyn College dashboard

Use the companion file `external_service_status_browser.php`.

Open it in a text editor and replace:

`https://YOUR-GITHUB-USERNAME.github.io/YOUR-REPOSITORY/status.json`

with the actual JSON URL from your Pages site.

Upload the PHP file to your web server and test it. This browser-based version loads the JSON from the visitor's browser, so the BC PHP server does not need outbound access to the providers or to GitHub Pages.

If browser loading fails, check the browser developer console. A CORS or content-security-policy restriction may be involved. In that case, ask network/security staff whether the published Pages hostname can be permitted for browser access, or whether the PHP server can be allowed to retrieve the one JSON endpoint.

## Refresh schedule and limitations

- The workflow is scheduled every five minutes, offset to minute 2 to avoid the top of the hour.
- GitHub scheduled workflows can be delayed during high load; this is not a guaranteed real-time monitoring SLA.
- Scheduled workflows run from the repository's default branch.
- GitHub may disable scheduled workflows in public repositories after 60 days without repository activity. Review the Actions tab periodically.
- The data is public. Do not add credentials, tokens, internal URLs, or tenant-specific health data.
- The Microsoft feed is a public update feed, not a tenant health API. An empty feed does not mean all Microsoft 365 services are operational.
- The provider status feeds are controlled by the providers and can change without notice.

## Files

- `scripts/check_services.py` — fetches, parses, and normalizes provider feeds.
- `.github/workflows/refresh-status.yml` — runs the monitor and publishes GitHub Pages.
- `docs/status.json` — cached status data, updated automatically.
- `docs/index.html` — simple landing page.
- `external_service_status_browser.php` — dashboard front end for the BC server.
