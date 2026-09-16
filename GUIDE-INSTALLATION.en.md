# LinkBay: Installation and User Guide

Thank you for choosing **LinkBay**, the eBay connector for PrestaShop.
This guide walks you through installation, configuration and stock/price synchronization.

---

## 1. Overview

LinkBay **imports your eBay listings** into PrestaShop and **synchronizes stock** in both directions, continuously through its built-in cron. It also handles your **eBay orders** (customer, address, products), **variations**, **taxes**, **multi-marketplace**, a **stock buffer** and **dynamic pricing**.

> **No eBay developer account required.** The eBay application and the activation service are provided by Beassisted: just click **"Connect to eBay"** and authorize your seller account.

---

## 2. Requirements

| Item | Requirement |
|---|---|
| PrestaShop | 1.7.8 or higher |
| PHP | 7.4 or higher |
| eBay | An active **seller** account |

---

## 3. Installation

1. In the back office: **Modules → Module Manager**.
2. Click **"Add a new module"** and upload `linkbay.zip`.
3. Click **"Install"**. The module creates its own tables and its **LinkBay** menu (no PrestaShop table is modified).

---

## 4. Connect to eBay

1. Go to **LinkBay → Configuration**.
2. Click **"Connect to eBay"**.
3. Log in to your eBay **seller** account and **authorize** the application.
4. The shop retrieves its access tokens automatically: no code to enter.

> ⚠️ **Maintenance mode**: disable maintenance mode while connecting (**Shop Parameters → General → Maintenance → "Enable shop"**). eBay sends the browser back to a shop URL, which the maintenance page blocks.

> 💬 Need help? **contact@beassistnow.com**

---

## 5. Recommended settings

In **LinkBay → Configuration**:

- **eBay username**: your seller username (e.g. `bridgefurb`). It is detected automatically from your first eBay order.
- **eBay marketplaces**: tick the eBay site(s) where you sell (France, Germany, UK…).
- **Tax rule for imported products**: choose the PrestaShop rule applied **to imported products**. eBay includes VAT; the module converts to tax-excluded price.
  - ⚠️ If you use a **third-party VAT module**, select **"No tax rule"** to avoid any conflict.
- **Default PrestaShop category**: the destination category.
- **Stock buffer**: keep a safety margin (e.g. send 80% of the real stock).
- **Competitive price rules (dynamic pricing)**: create your rules (e.g. "if stock > 50, lower by 5%; if stock < 5, raise by 10%").
- **Demo mode**: off by default. Enable it to test the module with a simulated catalog, without an eBay account.

---

## 6. Usage

### Automatic import
The **built-in cron** imports your active listings and syncs stock. Its frequency is configurable (default: 15 min) and no server cron is required. The first import can take several minutes depending on the number of products (over 2 hours for some shops with more than 500 products).

### Manual import
**LinkBay → Import**: browse the eBay categories through the **dropdown**, tick the listings, then **"Import selected"**.

### eBay orders
The module recreates your eBay orders in PrestaShop (customer, address, products), marks them as paid and updates stock automatically.

### Dashboard
**LinkBay → Dashboard**: a checklist of issues to fix, with **"Repair automatically"** (e.g. obsolete combinations, import failures, missing images). One click.

---

## 7. Compatibility with your other modules

- LinkBay manages **only products mapped to eBay**. It never modifies products you manage elsewhere.
- It never changes the shop's **global tax settings**.
- The **"Compatibility & conflicts"** card lists active modules that also react to product changes.
- **VAT**: if a third-party module handles VAT, choose **"No tax rule"** in LinkBay: that module keeps working, with no conflict.

---

## 8. Troubleshooting

| Issue | Solution |
|---|---|
| "invalid_grant" after returning from eBay | Connection already succeeded (duplicate callback call). Reload the back office. |
| Listings not found | Check your **eBay username** and the **marketplaces** selected. |
| Prices unchanged | Make sure a price rule matches the current stock. |
| Connection lost | Click **"Connect to eBay"** again in the configuration. |

---

## 9. Support

📧 **contact@beassistnow.com**: Beassisted is available for setup and any question.

---

*LinkBay · © Beassisted*
