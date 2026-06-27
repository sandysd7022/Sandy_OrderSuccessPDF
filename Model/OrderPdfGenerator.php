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
use Zend_Pdf_Page;
use Zend_Pdf_Style;

class OrderPdfGenerator
{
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

        $this->drawTitle('Order Details');
        $this->drawText('Order #: ' . $order->getIncrementId(), 30, true);
        $this->drawText(
            'Order Date: ' . $this->timezone->formatDateTime(
                $order->getCreatedAt(),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::SHORT
            )
        );
        $this->drawText('Order Status: ' . $order->getStatusLabel());
        $this->drawText('Customer: ' . $this->getCustomerName($order));
        $this->drawText('Email: ' . $order->getCustomerEmail());

        $this->drawSection('Billing Address');
        $this->drawMultilineText($this->formatAddress($order->getBillingAddress()));

        if (!$order->getIsVirtual()) {
            $this->drawSection('Shipping Address');
            $this->drawMultilineText($this->formatAddress($order->getShippingAddress()));
            $this->drawText('Shipping Method: ' . $order->getShippingDescription(), 18);
        }

        $this->drawText('Payment Method: ' . $order->getPayment()->getMethodInstance()->getTitle(), 18);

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

    private function drawTitle($text)
    {
        $this->setBoldFont(18);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.12, 0.12, 0.12));
        $this->page->drawText($text, 40, $this->y, 'UTF-8');
        $this->y -= 28;
        $this->setRegularFont(10);
    }

    private function drawSection($text)
    {
        $this->ensureSpace(34);
        $this->y -= 12;
        $this->setBoldFont(12);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0.1, 0.1, 0.1));
        $this->page->drawText($text, 40, $this->y, 'UTF-8');
        $this->y -= 18;
        $this->setRegularFont(10);
    }

    private function drawText($text, $after = 14, $bold = false)
    {
        $this->ensureSpace(18);
        $bold ? $this->setBoldFont(10) : $this->setRegularFont(10);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
        $this->page->drawText($this->cleanText($text), 40, $this->y, 'UTF-8');
        $this->y -= $after;
    }

    private function drawMultilineText(array $lines)
    {
        foreach ($lines as $line) {
            $this->drawText($line);
        }
    }

    private function drawItems(Order $order)
    {
        $this->drawSection('Items Ordered');
        $this->ensureSpace(38);

        $this->page->setFillColor(new Zend_Pdf_Color_GrayScale(0.92));
        $this->page->drawRectangle(40, $this->y + 8, 555, $this->y - 12);
        $this->page->setFillColor(new Zend_Pdf_Color_Rgb(0, 0, 0));
        $this->setBoldFont(9);
        $this->page->drawText('Product', 45, $this->y - 5, 'UTF-8');
        $this->page->drawText('SKU', 275, $this->y - 5, 'UTF-8');
        $this->page->drawText('Qty', 380, $this->y - 5, 'UTF-8');
        $this->page->drawText('Price', 425, $this->y - 5, 'UTF-8');
        $this->page->drawText('Subtotal', 500, $this->y - 5, 'UTF-8');
        $this->y -= 26;

        $this->setRegularFont(9);
        foreach ($order->getAllVisibleItems() as $item) {
            $this->ensureSpace(30);
            $nameLines = $this->splitText($item->getName(), 42);
            $rowHeight = max(count($nameLines) * 12, 18);

            foreach ($nameLines as $index => $line) {
                $this->page->drawText($this->cleanText($line), 45, $this->y - ($index * 12), 'UTF-8');
            }

            $this->page->drawText($this->cleanText($item->getSku()), 275, $this->y, 'UTF-8');
            $this->page->drawText((string)(float)$item->getQtyOrdered(), 380, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getPrice()), 425, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $item->getRowTotal()), 500, $this->y, 'UTF-8');
            $this->y -= $rowHeight;
        }
    }

    private function drawTotals(Order $order)
    {
        $this->drawSection('Order Totals');
        $totals = [
            'Subtotal' => $order->getSubtotal(),
            'Shipping & Handling' => $order->getShippingAmount(),
            'Discount' => $order->getDiscountAmount(),
            'Tax' => $order->getTaxAmount(),
            'Grand Total' => $order->getGrandTotal(),
        ];

        foreach ($totals as $label => $amount) {
            if ((float)$amount == 0.0 && !in_array($label, ['Subtotal', 'Grand Total'], true)) {
                continue;
            }

            $this->ensureSpace(18);
            $label === 'Grand Total' ? $this->setBoldFont(11) : $this->setRegularFont(10);
            $this->page->drawText($label . ':', 380, $this->y, 'UTF-8');
            $this->page->drawText($this->formatPrice($order, $amount), 485, $this->y, 'UTF-8');
            $this->y -= 16;
        }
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
