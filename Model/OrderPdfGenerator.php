<?php

namespace Sandy\OrderSuccessPDF\Model;

use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\Escaper;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order;
use Zend_Pdf;
use Zend_Pdf_Color_GrayScale;
use Zend_Pdf_Color_Rgb;
use Zend_Pdf_Font;
use Zend_Pdf_Image;
use Zend_Pdf_Page;
use Zend_Pdf_Style;

class OrderPdfGenerator
{
    private const PAGE_LEFT = 40;
    private const PAGE_RIGHT = 555;
    private const PAGE_WIDTH = 515;

    /**
     * @var TimezoneInterface
     */
    private $timezone;

    /**
     * @var CurrencyFactory
     */
    private $currencyFactory;

    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @var Zend_Pdf
     */
    private $pdf;

    /**
     * @var Zend_Pdf_Page
     */
    private $page;

    /**
     * @var int
     */
    private $y;

    public function __construct(
        TimezoneInterface $timezone,
        CurrencyFactory $currencyFactory,
        Escaper $escaper
    ) {
        $this->timezone = $timezone;
        $this->currencyFactory = $currencyFactory;
        $this->escaper = $escaper;
    }

    public function getPdf(Order $order)
    {
        $this->pdf = new Zend_Pdf();
        $this->newPage();

        $this->drawHeader($order);
        $this->drawOrderSummary($order);
        $this->drawAddresses($order);
        $this->drawMethods($order);
        $this->drawItems($order);
        $this->drawTotals($order);

        return $this->pdf;
    }

    private function newPage()
    {
        $this->page = new Zend_Pdf_Page(Zend_Pdf_Page::SIZE_A4);
        $this->pdf->pages[] = $this->page;
        $this->y = 800;
        $this->setRegularFont(10);
    }

    private function ensureSpace($height)
    {
        if ($this->y - $height < 40) {
            $this->newPage();
        }
    }

    private function drawHeader(Order $order)
    {
        $logoPath = __DIR__ . '/../view/frontend/web/images/logo-dulcefina.png';

        if (is_readable($logoPath)) {
            try {
                $image = Zend_Pdf_Image::imageWithPath($logoPath);
                $this->page->drawImage($image, self::PAGE_LEFT, 755, 215, 805);
            } catch (\Exception $exception) {
                $this->drawBrandFallback();
            }
        } else {
            $this->drawBrandFallback();
        }

        $this->setBoldFont(20);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.08, 0.08, 0.08));
        $this->page->drawText('Order Details', 365, 790, 'UTF-8');

        $this->setBoldFont(10);
        $this->page->drawText('Order #: ' . $order->getIncrementId(), 365, 768, 'UTF-8');
        $this->y = 735;
    }

    private function drawBrandFallback()
    {
        $this->setBoldFont(16);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.1, 0.36, 0.28));
        $this->page->drawText('dulcefina', self::PAGE_LEFT, 780, 'UTF-8');
    }

    private function drawOrderSummary(Order $order)
    {
        $this->ensureSpace(92);
        $top = $this->y;
        $bottom = $top - 82;

        $this->drawBox(self::PAGE_LEFT, $top, self::PAGE_WIDTH, 82);
        $this->drawBoxTitle('Order Summary', self::PAGE_LEFT + 10, $top - 18);

        $lines = [
            'Order Date: ' . $this->timezone->formatDateTime(
                $order->getCreatedAt(),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::SHORT
            ),
            'Order Status: ' . $order->getStatusLabel(),
            'Customer: ' . $this->getCustomerName($order),
            'Email: ' . $order->getCustomerEmail(),
        ];

        $lineY = $top - 38;
        foreach ($lines as $line) {
            $this->drawValueText($line, self::PAGE_LEFT + 10, $lineY);
            $lineY -= 13;
        }

        $this->y = $bottom - 16;
    }

    private function drawAddresses(Order $order)
    {
        $this->ensureSpace(142);
        $top = $this->y;
        $boxHeight = 126;
        $boxWidth = 247;
        $gap = 21;

        $billingLines = $this->formatAddress($order->getBillingAddress());
        $shippingLines = $order->getIsVirtual()
            ? ['No shipping address required for virtual order.']
            : $this->formatAddress($order->getShippingAddress());

        $this->drawAddressBox('Billing Address', $billingLines, self::PAGE_LEFT, $top, $boxWidth, $boxHeight);
        $this->drawAddressBox('Shipping Address', $shippingLines, self::PAGE_LEFT + $boxWidth + $gap, $top, $boxWidth, $boxHeight);

        $this->y = $top - $boxHeight - 16;
    }

    private function drawAddressBox($title, array $lines, $x, $top, $width, $height)
    {
        $this->drawBox($x, $top, $width, $height);
        $this->drawBoxTitle($title, $x + 10, $top - 18);

        $lineY = $top - 39;
        foreach ($lines as $line) {
            foreach ($this->splitText($line, 35) as $wrappedLine) {
                if ($lineY < $top - $height + 12) {
                    return;
                }
                $this->drawValueText($wrappedLine, $x + 10, $lineY);
                $lineY -= 13;
            }
        }
    }

    private function drawMethods(Order $order)
    {
        $this->ensureSpace(78);
        $top = $this->y;
        $height = 66;

        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(1, 0.98, 0.9));
        $this->page->drawRectangle(self::PAGE_LEFT, $top, self::PAGE_RIGHT, $top - $height);
        $this->drawBox(self::PAGE_LEFT, $top, self::PAGE_WIDTH, $height);
        $this->drawBoxTitle('Shipping & Payment', self::PAGE_LEFT + 10, $top - 18);

        $shippingMethod = $order->getIsVirtual()
            ? 'No shipping method required'
            : (string)$order->getShippingDescription();
        $paymentMethod = (string)$order->getPayment()->getMethodInstance()->getTitle();

        $this->drawLabelValue('Shipping Method:', $shippingMethod, self::PAGE_LEFT + 10, $top - 39, 128, 58);
        $this->drawLabelValue('Payment Method:', $paymentMethod, self::PAGE_LEFT + 10, $top - 55, 128, 58);

        $this->y = $top - $height - 16;
    }

    private function drawItems(Order $order)
    {
        $this->ensureSpace(80);
        $this->drawSectionHeader('Items Ordered');

        $tableTop = $this->y;
        $this->page->setFillColor(new Zend_Pdf_Color_GrayScale(0.92));
        $this->page->drawRectangle(self::PAGE_LEFT, $tableTop, self::PAGE_RIGHT, $tableTop - 24);
        $this->drawBox(self::PAGE_LEFT, $tableTop, self::PAGE_WIDTH, 24);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
        $this->setBoldFont(9);
        $this->page->drawText('Product', 48, $tableTop - 16, 'UTF-8');
        $this->page->drawText('SKU', 282, $tableTop - 16, 'UTF-8');
        $this->page->drawText('Qty', 377, $tableTop - 16, 'UTF-8');
        $this->page->drawText('Price', 420, $tableTop - 16, 'UTF-8');
        $this->page->drawText('Subtotal', 493, $tableTop - 16, 'UTF-8');
        $this->y = $tableTop - 34;

        foreach ($order->getAllVisibleItems() as $item) {
            $nameLines = $this->splitText($item->getName(), 38);
            $rowHeight = max(count($nameLines) * 12, 24);
            $this->ensureSpace($rowHeight + 8);

            $rowTop = $this->y + 10;
            $this->drawBox(self::PAGE_LEFT, $rowTop, self::PAGE_WIDTH, $rowHeight + 8, new Zend_Pdf_Color_GrayScale(0.82));

            $this->setRegularFont(9);
            foreach ($nameLines as $index => $line) {
                $this->page->drawText($this->cleanText($line), 48, $this->y - ($index * 12), 'UTF-8');
            }

            $this->page->drawText($this->cleanText($item->getSku()), 282, $this->y, 'UTF-8');
            $this->page->drawText((string)(float)$item->getQtyOrdered(), 377, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getPrice()), 420, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getRowTotal()), 493, $this->y, 'UTF-8');
            $this->y -= $rowHeight + 8;
        }

        $this->y -= 4;
    }

    private function drawTotals(Order $order)
    {
        $discountDescription = trim((string)$order->getDiscountDescription());
        $discountLabel = $discountDescription !== ''
            ? 'Discount (' . $discountDescription . ')'
            : 'Discount';
        $totals = [
            'Subtotal' => $order->getSubtotal(),
            'Shipping & Handling' => $order->getShippingAmount(),
            $discountLabel => $order->getDiscountAmount(),
            'Tax' => $order->getTaxAmount(),
            'Grand Total' => $order->getGrandTotal(),
        ];

        $visibleTotals = [];
        foreach ($totals as $label => $amount) {
            if ((float)$amount == 0.0 && !in_array($label, ['Subtotal', 'Grand Total'], true)) {
                continue;
            }
            $visibleTotals[$label] = $amount;
        }

        $boxHeight = 38 + (count($visibleTotals) * 18);
        $this->ensureSpace($boxHeight + 10);

        $top = $this->y;
        $this->drawBox(315, $top, 240, $boxHeight);
        $this->drawBoxTitle('Order Totals', 327, $top - 18);

        $lineY = $top - 40;
        foreach ($visibleTotals as $label => $amount) {
            $isGrandTotal = $label === 'Grand Total';
            $isGrandTotal ? $this->setBoldFont(11) : $this->setRegularFont(10);
            $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
            $this->page->drawText($this->cleanText($label . ':'), 327, $lineY, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $amount), 485, $lineY, 'UTF-8');
            $lineY -= 18;
        }

        $this->y = $top - $boxHeight - 16;
    }

    private function drawSectionHeader($title)
    {
        $this->ensureSpace(30);
        $this->setBoldFont(13);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.08, 0.08, 0.08));
        $this->page->drawText($title, self::PAGE_LEFT, $this->y, 'UTF-8');
        $this->y -= 16;
    }

    private function drawBoxTitle($title, $x, $y)
    {
        $this->setBoldFont(11);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.08, 0.08, 0.08));
        $this->page->drawText($this->cleanText($title), $x, $y, 'UTF-8');
        $this->setRegularFont(10);
    }

    private function drawLabelValue($label, $value, $x, $y, $labelWidth, $wrapLength)
    {
        $this->setBoldFont(10);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
        $this->page->drawText($label, $x, $y, 'UTF-8');

        $this->setRegularFont(10);
        $lineY = $y;
        foreach ($this->splitText($value, $wrapLength) as $index => $line) {
            $this->page->drawText($this->cleanText($line), $x + $labelWidth, $lineY - ($index * 12), 'UTF-8');
        }
    }

    private function drawValueText($text, $x, $y)
    {
        $this->setRegularFont(10);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
        $this->page->drawText($this->cleanText($text), $x, $y, 'UTF-8');
    }

    private function drawBox($x, $top, $width, $height, $color = null)
    {
        $this->page->setLineColor($color ?: new Zend_Pdf_Color_GrayScale(0.35));
        $this->page->setLineWidth(0.7);
        $this->page->drawRectangle($x, $top, $x + $width, $top - $height, Zend_Pdf_Page::SHAPE_DRAW_STROKE);
    }

    private function formatAddress($address)
    {
        if (!$address) {
            return ['N/A'];
        }

        $lines = [
            trim($address->getName()),
            trim(implode(', ', $address->getStreet())),
            trim($address->getCity() . ', ' . $address->getRegion() . ' ' . $address->getPostcode()),
            trim($address->getCountryId()),
            trim('Telephone: ' . $address->getTelephone()),
        ];

        return array_values(array_filter($lines));
    }

    private function getCustomerName(Order $order)
    {
        $name = trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname());

        if ($name !== '') {
            return $name;
        }

        $billingAddress = $order->getBillingAddress();
        return $billingAddress ? $billingAddress->getName() : 'Guest';
    }

    private function formatPrice(Order $order, $amount)
    {
        $currency = $this->currencyFactory->create()->load($order->getOrderCurrencyCode());
        return $currency->formatPrecision($amount, 2, [], false);
    }

    private function splitText($text, $length)
    {
        return explode("\n", wordwrap($this->cleanText($text), $length, "\n", true));
    }

    private function cleanText($text)
    {
        return html_entity_decode($this->escaper->escapeHtml((string)$text), ENT_QUOTES, 'UTF-8');
    }

    private function setRegularFont($size)
    {
        $style = new Zend_Pdf_Style();
        $style->setFont(Zend_Pdf_Font::fontWithName(Zend_Pdf_Font::FONT_HELVETICA), $size);
        $this->page->setStyle($style);
    }

    private function setBoldFont($size)
    {
        $style = new Zend_Pdf_Style();
        $style->setFont(Zend_Pdf_Font::fontWithName(Zend_Pdf_Font::FONT_HELVETICA_BOLD), $size);
        $this->page->setStyle($style);
    }
}
