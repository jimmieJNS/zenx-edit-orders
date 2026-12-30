<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Edit Orders admin observer.
 *
 * Adds an "Edit Order" button to the admin order screen
 * (Customers -> Orders -> open an order): one at the top beside the
 * order navigation (NOTIFY_ADMIN_ORDERS_UPPER_BUTTONS) and one at
 * the bottom beside Invoice / Packing Slip
 * (NOTIFY_ADMIN_ORDERS_EDIT_BUTTONS). Both open the zenX Edit
 * Orders editor for that same order. No core files are modified.
 *
 * @license GNU General Public License v2.0
 */
class zcObserverZenxEditOrders extends base
{
    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_ADMIN_ORDERS_UPPER_BUTTONS',
            'NOTIFY_ADMIN_ORDERS_EDIT_BUTTONS',
        ]);
    }

    private function editButton($oID): string
    {
        $oID = (int)$oID;
        if (empty($_SESSION['admin_id']) || $oID <= 0) {
            return '';
        }
        if (defined('ZENX_EDIT_ORDERS_ENABLED') && ZENX_EDIT_ORDERS_ENABLED === 'false') {
            return '';
        }
        $page = defined('FILENAME_ZENX_EDIT_ORDERS') ? FILENAME_ZENX_EDIT_ORDERS : 'zenx_edit_orders';
        // zen_href_link() output is already escaped for use in href;
        // do not escape it again or the query string breaks.
        $href = zen_href_link($page, 'oID=' . $oID);
        $label = defined('BUTTON_ZENX_EDIT_ORDER') ? BUTTON_ZENX_EDIT_ORDER : 'Edit Order';
        return '<a role="button" class="btn btn-primary" href="' . $href . '">'
            . '<i class="fa-solid fa-pen-to-square" aria-hidden="true">&nbsp;</i>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a> ';
    }

    public function updateNotifyAdminOrdersUpperButtons(&$callingClass, $notifier, $oID, &$leftSideButtons, &$rightSideButtons)
    {
        $leftSideButtons .= $this->editButton($oID);
    }

    public function updateNotifyAdminOrdersEditButtons(&$callingClass, $notifier, $oID, $order, &$extraButtons)
    {
        $extraButtons .= $this->editButton($oID);
    }
}
