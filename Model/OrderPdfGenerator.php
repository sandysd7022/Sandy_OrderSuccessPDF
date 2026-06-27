<?php

namespace Sandy\OrderSuccessPDF\Model;

use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\Escaper;
use Magento\Framework\Module\Dir\Reader as ModuleDirReader;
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
    private const SECTION_GAP = 22;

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
     * @var ModuleDirReader
     */
    private $moduleDirReader;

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
        Escaper $escaper,
        ModuleDirReader $moduleDirReader
    ) {
        $this->timezone = $timezone;
        $this->currencyFactory = $currencyFactory;
        $this->escaper = $escaper;
        $this->moduleDirReader = $moduleDirReader;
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
        $logoPath = $this->moduleDirReader->getModuleDir('', 'Sandy_OrderSuccessPDF')
            . '/view/frontend/web/images/logo-dulcefina.png';

        if (is_readable($logoPath)) {
            try {
                $image = Zend_Pdf_Image::imageWithPath($logoPath);
                $this->page->drawImage($image, self::PAGE_LEFT, 752, 190, 825);
            } catch (\Exception $exception) {
                $this->drawBrandFallback();
            }
        } else {
            $this->drawBrandFallback();
        }

        $this->setBoldFont(20);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.08, 0.08, 0.08));
        $this->page->drawText('Receipt', 365, 790, 'UTF-8');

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
        $boxHeight = 112;
        $this->ensureSpace($boxHeight + self::SECTION_GAP);
        $top = $this->y;
        $bottom = $top - $boxHeight;

        $this->drawBox(self::PAGE_LEFT, $top, self::PAGE_WIDTH, $boxHeight);
        $this->drawBoxTitle('Order Summary', self::PAGE_LEFT + 10, $top - 22);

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

        $lineY = $top - 42;
        foreach ($lines as $line) {
            $this->drawValueText($line, self::PAGE_LEFT + 10, $lineY);
            $lineY -= 17;
        }

        $this->y = $bottom - self::SECTION_GAP;
    }

    private function drawAddresses(Order $order)
    {
        $this->ensureSpace(152);
        $top = $this->y;
        $boxHeight = 148;
        $boxWidth = 247;
        $gap = 21;

        $billingLines = $this->formatAddress($order->getBillingAddress());
        $shippingLines = $order->getIsVirtual()
            ? ['No shipping address required for virtual order.']
            : $this->formatAddress($order->getShippingAddress());

        $this->drawAddressBox('Billing Address', $billingLines, self::PAGE_LEFT, $top, $boxWidth, $boxHeight);
        $this->drawAddressBox('Shipping Address', $shippingLines, self::PAGE_LEFT + $boxWidth + $gap, $top, $boxWidth, $boxHeight);

        $this->y = $top - $boxHeight - self::SECTION_GAP;
    }

    private function drawAddressBox($title, array $lines, $x, $top, $width, $height)
    {
        $this->drawBox($x, $top, $width, $height);
        $this->drawBoxTitle($title, $x + 10, $top - 22);

        $lineY = $top - 42;
        foreach ($lines as $line) {
            foreach ($this->splitText($line, 35) as $wrappedLine) {
                if ($lineY < $top - $height + 22) {
                    return;
                }
                $this->drawValueText($wrappedLine, $x + 10, $lineY);
                $lineY -= 17;
            }
        }
    }

    private function drawMethods(Order $order)
    {
        $this->ensureSpace(96);
        $top = $this->y;
        $height = 92;

        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(1, 0.98, 0.9));
        $this->page->drawRectangle(self::PAGE_LEFT, $top, self::PAGE_RIGHT, $top - $height);
        $this->drawBox(self::PAGE_LEFT, $top, self::PAGE_WIDTH, $height);
        $this->drawBoxTitle('Shipping & Payment', self::PAGE_LEFT + 10, $top - 22);

        $shippingMethod = $order->getIsVirtual()
            ? 'No shipping method required'
            : (string)$order->getShippingDescription();
        $paymentMethod = (string)$order->getPayment()->getMethodInstance()->getTitle();

        $this->drawLabelValue('Shipping Method:', $shippingMethod, self::PAGE_LEFT + 10, $top - 44, 128, 58);
        $this->drawLabelValue('Payment Method:', $paymentMethod, self::PAGE_LEFT + 10, $top - 66, 128, 58);

        $this->y = $top - $height - self::SECTION_GAP;
    }

    private function drawItems(Order $order)
    {
        $this->ensureSpace(80);
        $this->drawSectionHeader('Items Ordered');

        $tableTop = $this->y;
        $this->page->setFillColor(new Zend_Pdf_Color_GrayScale(0.92));
        $this->page->drawRectangle(self::PAGE_LEFT, $tableTop, self::PAGE_RIGHT, $tableTop - 30);
        $this->drawBox(self::PAGE_LEFT, $tableTop, self::PAGE_WIDTH, 30);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
        $this->setBoldFont(9);
        $this->page->drawText('Product', 48, $tableTop - 19, 'UTF-8');
        $this->page->drawText('SKU', 250, $tableTop - 19, 'UTF-8');
        $this->page->drawText('Qty', 318, $tableTop - 19, 'UTF-8');
        $this->page->drawText('Price', 360, $tableTop - 19, 'UTF-8');
        $this->page->drawText('Discount', 415, $tableTop - 19, 'UTF-8');
        $this->page->drawText('Subtotal', 493, $tableTop - 19, 'UTF-8');
        $this->y = $tableTop - 48;

        foreach ($order->getAllVisibleItems() as $item) {
            $nameLines = $this->splitText($item->getName(), 32);
            $lineSpacing = 15;
            $contentHeight = count($nameLines) * $lineSpacing;
            $rowHeight = max($contentHeight + 24, 44);
            $this->ensureSpace($rowHeight);

            $rowTop = $this->y + 16;
            $this->drawBox(self::PAGE_LEFT, $rowTop, self::PAGE_WIDTH, $rowHeight, new Zend_Pdf_Color_GrayScale(0.82));

            $this->setRegularFont(9);
            foreach ($nameLines as $index => $line) {
                $this->page->drawText($this->cleanText($line), 48, $this->y - ($index * $lineSpacing), 'UTF-8');
            }

            $this->page->drawText($this->cleanText($item->getSku()), 250, $this->y, 'UTF-8');
            $this->page->drawText((string)(float)$item->getQtyOrdered(), 318, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getPrice()), 360, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getDiscountAmount()), 415, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getRowTotal()), 493, $this->y, 'UTF-8');
            $this->y -= $rowHeight;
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
            ['label' => 'Subtotal', 'amount' => $order->getSubtotal(), 'required' => true, 'code' => 'subtotal'],
            ['label' => $discountLabel, 'amount' => $order->getDiscountAmount(), 'required' => false, 'code' => 'discount'],
            ['label' => 'Tax', 'amount' => $order->getTaxAmount(), 'required' => false, 'code' => 'tax'],
            ['label' => 'Shipping & Handling', 'amount' => $order->getShippingAmount(), 'required' => false, 'code' => 'shipping'],
            ['label' => 'Grand Total', 'amount' => $order->getGrandTotal(), 'required' => true, 'code' => 'grand_total'],
        ];

        $visibleTotals = [];
        foreach ($totals as $total) {
            if ((float)$total['amount'] == 0.0 && !$total['required']) {
                continue;
            }
            $total['label_lines'] = $this->splitText($total['label'], 27);
            $total['row_height'] = $total['code'] === 'discount'
                ? $this->getDiscountTotalRowHeight($total['label'])
                : max(count($total['label_lines']) * 14, 21);
            $visibleTotals[] = $total;
        }

        $boxHeight = 52;
        foreach ($visibleTotals as $total) {
            $boxHeight += $total['row_height'];
        }

        $this->ensureSpace($boxHeight + 10);

        $top = $this->y;
        $boxX = 285;
        $boxWidth = 270;
        $labelX = $boxX + 12;
        $amountX = $boxX + 202;
        $this->drawBox($boxX, $top, $boxWidth, $boxHeight);
        $this->drawBoxTitle('Order Totals', $labelX, $top - 22);

        $lineY = $top - 48;
        foreach ($visibleTotals as $total) {
            $rowHeight = $total['row_height'];
            $isGrandTotal = $total['code'] === 'grand_total';
            $isGrandTotal ? $this->setBoldFont(11) : $this->setRegularFont(10);
            $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));

            if ($total['code'] === 'discount') {
                $this->drawDiscountTotalLabel($total['label'], $labelX, $lineY);
            } else {
                foreach ($total['label_lines'] as $index => $labelLine) {
                    $suffix = $index === count($total['label_lines']) - 1 ? ':' : '';
                    $this->page->drawText($this->cleanText($labelLine . $suffix), $labelX, $lineY - ($index * 14), 'UTF-8');
                }
            }

            $this->page->drawText($this->formatPrice($order, $total['amount']), $amountX, $lineY, 'UTF-8');
            $lineY -= $rowHeight;
        }

        $this->y = $top - $boxHeight - self::SECTION_GAP;
    }

    private function drawSectionHeader($title)
    {
        $this->ensureSpace(30);
        $this->setBoldFont(13);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.08, 0.08, 0.08));
        $this->page->drawText($title, self::PAGE_LEFT, $this->y, 'UTF-8');
        $this->y -= 22;
    }

    private function drawBoxTitle($title, $x, $y)
    {
        $this->setBoldFont(11);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.08, 0.08, 0.08));
        $this->page->drawText($this->cleanText($title), $x, $y, 'UTF-8');
        $this->setRegularFont(10);
    }

    private function drawDiscountTotalLabel($label, $x, $y)
    {
        if (!preg_match('/^Discount\s*\((.*)\)$/', $label, $matches)) {
            $this->page->drawText($this->cleanText($label . ':'), $x, $y, 'UTF-8');
            return;
        }

        $this->setRegularFont(10);
        $this->page->drawText('Discount:', $x, $y, 'UTF-8');

        $this->setRegularFont(8);
        $descriptionY = $y - 13;
        foreach ($this->splitText('(' . $matches[1] . ')', 38) as $index => $line) {
            $this->page->drawText($this->cleanText($line), $x, $descriptionY - ($index * 10), 'UTF-8');
        }

        $this->setRegularFont(10);
    }

    private function getDiscountTotalRowHeight($label)
    {
        if (!preg_match('/^Discount\s*\((.*)\)$/', $label, $matches)) {
            return 21;
        }

        return 20 + (count($this->splitText('(' . $matches[1] . ')', 38)) * 10);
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
