-- Apply once when deploying the transaction discount-origin migration.
-- Existing rows intentionally remain NULL because their historical source cannot
-- be reconstructed safely from current package/discount configuration.

ALTER TABLE `request_items`
    ADD COLUMN `is_custom_discount` TINYINT(1) NULL
    AFTER `item_discount`;

ALTER TABLE `sale_invoice_items`
    ADD COLUMN `is_custom_discount` TINYINT(1) NULL
    AFTER `item_discount`;
