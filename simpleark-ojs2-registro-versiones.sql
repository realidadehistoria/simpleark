-- OJS 2.4.8-5, Simple ARK 0.1.0.0. Only for existing, already copied plugins.
-- Back up the database. Do not run if the plugin directory is absent or if another release is installed.
-- Does not change existing version histories, ARKs, or plugin settings.
START TRANSACTION;
INSERT INTO `versions` (`major`,`minor`,`revision`,`build`,`date_installed`,`current`,`product_type`,`product`,`product_class_name`,`lazy_load`,`sitewide`)
SELECT 0,1,0,0,NOW(),1,'plugins.generic','simplearkroutebridge','SimpleArkRouteBridgePlugin',0,1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `versions` WHERE `product_type`='plugins.generic' AND `product`='simplearkroutebridge');
INSERT INTO `versions` (`major`,`minor`,`revision`,`build`,`date_installed`,`current`,`product_type`,`product`,`product_class_name`,`lazy_load`,`sitewide`)
SELECT 0,1,0,0,NOW(),1,'plugins.pubIds','simplearkpubid','SimpleArkPubIdPlugin',1,0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `versions` WHERE `product_type`='plugins.pubIds' AND `product`='simplearkpubid');
COMMIT;
SELECT `product_type`,`product`,`major`,`minor`,`revision`,`build`,`current`,`lazy_load`,`sitewide`,`product_class_name`
FROM `versions` WHERE (`product_type`='plugins.generic' AND `product`='simplearkroutebridge') OR (`product_type`='plugins.pubIds' AND `product`='simplearkpubid');
