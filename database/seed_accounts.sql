-- Starter chart of accounts.
-- REPLACE THESE with DK Trading's real account titles before the
-- first live voucher. Applied once, on first launch only.
INSERT OR IGNORE INTO accounts (code, title) VALUES
  ('1000','Cash in Bank'),
  ('1010','Petty Cash'),
  ('1100','Accounts Receivable'),
  ('1200','Merchandise Inventory'),
  ('2000','Accounts Payable'),
  ('2200','Withholding Tax Payable'),
  ('5000','Purchases'),
  ('5100','Freight and Handling'),
  ('6000','Salaries and Wages'),
  ('6100','Rent Expense'),
  ('6110','Utilities - Electricity'),
  ('6120','Utilities - Water'),
  ('6130','Communication and Internet'),
  ('6200','Fuel and Oil'),
  ('6210','Repairs and Maintenance'),
  ('6300','Office Supplies'),
  ('6400','Taxes and Licenses'),
  ('6500','Professional Fees'),
  ('6700','Transportation and Travel'),
  ('6900','Miscellaneous Expense');
