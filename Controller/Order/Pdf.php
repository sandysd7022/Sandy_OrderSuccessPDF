<?php

namespace Sandy\OrderSuccessPDF\Controller\Order;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Sandy\OrderSuccessPDF\Model\OrderPdfGenerator;

class Pdf extends Action
{
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var OrderRepositoryInterface
     */
    private $orderRepository;

    /**
     * @var FileFactory
     */
    private $fileFactory;

    /**
     * @var DateTime
     */
    private $dateTime;

    /**
     * @var OrderPdfGenerator
     */
    private $orderPdfGenerator;

    /**
     * @var RedirectFactory
     */
    private $redirectFactory;

    public function __construct(
        Context $context,
        CheckoutSession $checkoutSession,
        OrderRepositoryInterface $orderRepository,
        FileFactory $fileFactory,
        DateTime $dateTime,
        OrderPdfGenerator $orderPdfGenerator,
        RedirectFactory $redirectFactory
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->orderRepository = $orderRepository;
        $this->fileFactory = $fileFactory;
        $this->dateTime = $dateTime;
        $this->orderPdfGenerator = $orderPdfGenerator;
        $this->redirectFactory = $redirectFactory;
        parent::__construct($context);
    }

    public function execute()
    {
        $orderId = (int)$this->checkoutSession->getLastOrderId();

        if (!$orderId) {
            return $this->redirectFactory->create()->setPath('checkout/onepage/success');
        }

        try {
            /** @var Order $order */
            $order = $this->orderRepository->get($orderId);
        } catch (NoSuchEntityException $exception) {
            return $this->redirectFactory->create()->setPath('checkout/onepage/success');
        }

        $pdf = $this->orderPdfGenerator->getPdf($order);
        $fileName = sprintf(
            'receipt-%s-%s.pdf',
            $order->getIncrementId(),
            $this->dateTime->date('Y-m-d_H-i-s')
        );

        return $this->fileFactory->create(
            $fileName,
            $pdf->render(),
            \Magento\Framework\App\Filesystem\DirectoryList::VAR_DIR,
            'application/pdf'
        );
    }
}
