<?php

namespace Sandy\OrderSuccessPDF\Block\Success;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class OrderPdf extends Template
{
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    public function __construct(
        Context $context,
        CheckoutSession $checkoutSession,
        array $data = []
    ) {
        $this->checkoutSession = $checkoutSession;
        parent::__construct($context, $data);
    }

    public function canShowDownloadButton()
    {
        return (bool)$this->checkoutSession->getLastRealOrderId();
    }

    public function getDownloadUrl()
    {
        return $this->getUrl('ordersuccesspdf/order/pdf');
    }
}
