# Pilot checklist (3–5 restaurants, 4–6 weeks)

SRS §15: "Pilot with 3–5 restaurants, assist menu setup, QR printing, employee training and campaign configuration.
Measure engagement, verified repeat visits and willingness to pay." Tick each line with date and initials.

## A. Before the pilot (platform team)
- [ ] Blockers B1–B4 and B14 resolved or explicitly accepted by the owner (blockers.md).
- [ ] Deployment approved separately and done with the runbook; smoke check passed; evidence saved.
- [ ] Restore of a real backup on the cPanel account tested (`backup:verify` exit 0) and the off-site copy routine named.
- [ ] Platform users have two-step sign-in; recovery codes stored offline.
- [ ] Pilot plan and prices set on **Plans** (e.g. free trial for the pilot period).
- [ ] Support contact (phone and e-mail) shown on **Settings**; incident roles agreed (incident-response.md).
- [ ] Swahili guides reviewed by a native speaker (or the risk accepted).
- [ ] Pilot agreement with each restaurant: duration, what is free, data protection, who signs off.

## B. Per restaurant — setup week
- [ ] Owner registered, e-mail verified, restaurant approved.
- [ ] Training sessions 1–3 done (training.md).
- [ ] Profile, hours, branding, branches, tables complete (**Restaurant setup** shows nothing missing).
- [ ] Real menu published in the base language (and Swahili/English names where wanted); prices checked by the owner.
- [ ] QR codes printed, placed and tested on at least two phones (one Android, one iPhone if available).
- [ ] Staff invited with the least role they need; every cashier redeemed a test voucher.
- [ ] Review links (e.g. Google) added; feedback QR placed.
- [ ] First offer and (if wanted) loyalty programme configured (session 4).

## C. Weekly during the pilot (per restaurant)
- [ ] Scans, unique visitors, vouchers claimed/redeemed, verified visits, repeat customers (2+ verified visits) noted
      from **Reports** into the pilot log.
- [ ] Feedback answered; problems and questions logged.
- [ ] Health page clean; no unexplained errors for this restaurant.
- [ ] Owner asked: what helped, what got in the way.

## D. End of the pilot (per restaurant)
- [ ] Final figures exported (CSV) and summarised: engagement, verified repeat visits, voucher redemptions.
- [ ] Willingness to pay asked (which plan, what price) and recorded.
- [ ] Acceptance sign-off sheet completed and signed by the real owner (acceptance-signoff.md).
- [ ] Decision: continue on a paid plan, continue free, or leave (data export or deletion as agreed).
