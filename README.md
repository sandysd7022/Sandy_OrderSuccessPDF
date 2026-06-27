# Sandy_OrderSuccessPDF order PDF download

This module adds a **Download Order Details PDF** button on the Magento 2 checkout success page.

The generated PDF includes the Dulcefina logo, bordered order sections, side-by-side billing and shipping addresses, highlighted shipping/payment methods, item details, and discount description in the totals block.

## Files

Place the `app/code/Sandy/OrderSuccessPDF` folder into your Magento root.

## Install / refresh

Run these commands from the Magento root:

```bash
php bin/magento module:enable Sandy_OrderSuccessPDF
php bin/magento setup:upgrade
php bin/magento cache:clean
php bin/magento cache:flush
```

In production mode, also run your normal static content deploy and DI compile commands.

## URL

The button points to:

```text
/ordersuccesspdf/order/pdf
```

The controller uses the checkout session's last order ID, so it is intended for the order that was just completed and shown on the success page.
