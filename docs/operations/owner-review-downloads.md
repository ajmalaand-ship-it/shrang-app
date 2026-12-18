# Private review packages on shrang.com

Ajmal separately authorized the reusable delivery service on December 17, 2026. Its scope is private review downloads only. It does not authorize deploying a candidate, making a public link, or granting a new login.

## Access

The existing HTTPS session must be signed into the specific active, verified, non-test Admin associated with this package. The account must not be pending deletion. Access is checked on every request. A URL contains only a package name and grants no access on its own. Archives and manifests live in the private owner-reviews directory under application storage outside the web root. The directory is mode 0700 and its files 0600. Responses must be attachments marked private and no-store. Expiration blocks new requests. It cannot recall previously downloaded copies.

## Publishing subsequent approvals for review

1. Use the application user and the live Laravel working directory. Inspect every archive entry and open the owner-facing materials. Exclude client records, private content, non-synthetic customer identifiers, credentials, source code, raw internal logs and operational secrets. Include only reviewed owner-facing evidence. Keep the working archive privately under the worktree-evidence root. Verify the ZIP and its checksum.
2. Choose a unique lower-case name with letters, digits and hyphens. Never reuse a published URL. The private CLI helper next to the original delivery evidence in /home/shrang/worktree-evidence/growth-2bc/publish-review.php accepts a package name, absolute archive path and expiration as Unix UTC seconds, in that order. Use the application PHP interpreter. It requires one eligible owner, refuses overwrites and limits a publication to eight days. Use seven days by default and give the owner an explicit expiry. If there is ambiguity about the owner, stop.
3. Verify https://shrang.com/owner-reviews/{package} without redirect following. Use the repository's isolated disposable live-check sessions and GET only. Verify signed-out denial, non-owner denial, owner attachment, private no-store response, full byte hash and denial again after the owner download. Retire disposable sessions promptly. Never expose cookies, user details, archive content or response bodies in logs. Do not use someone else's existing browser session. The original verification helper is package-specific. Update its target and reference archive together for each new package.
4. Send the verified clickable URL and expiry to Ajmal. The owner signs in on shrang.com before opening it. Record the publication and result. If the link fails, withhold it and investigate.
5. Revoke access by moving the exact package manifest out of the serving directory to private evidence. Preserve the original ZIP under the evidence retention policy. Retire expired serving copies after verifying the evidence copy. No public storage link, global cleanup change or new daemon is needed.

## Service rollback

The approved service is an additive GET route. First remove the package manifest from serving if exposure is suspected. Compare the current route file to its release checksum. Reverse only the owner review route hunk, preserving subsequent changes, or restore the exact pre-release file only if no later change exists. Re-run mandatory live verification and confirm that package access is closed. Keep historical evidence. No worker, provider, payment or database change is part of this rollback.
