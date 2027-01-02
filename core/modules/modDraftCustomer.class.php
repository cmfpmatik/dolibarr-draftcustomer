<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

class modDraftCustomer extends DolibarrModules
{
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 118010;
		$this->rights_class = 'draftcustomer';
		$this->family = 'financial';
		$this->name = 'DraftCustomer';
		$this->description = 'ModuleDraftCustomerDesc';
		$this->version = '1.0.3';
		$this->const_name = 'MAIN_MODULE_DRAFTCUSTOMER';
		$this->picto = 'bill';
		$this->phpmin = array(7, 2);
		$this->need_dolibarr_version = array(24, 0);
		$this->depends = array('modFacture', 'modSociete');
		$this->langfiles = array('draftcustomer@draftcustomer');
		$this->module_parts = array('hooks' => array('invoicecard'));
		$this->rights = array();
		$this->rights[0][0] = 11801001;
		$this->rights[0][1] = 'Change the customer on a draft invoice';
		$this->rights[0][3] = 0;
		$this->rights[0][4] = 'invoice';
		$this->rights[0][5] = 'change';
	}

	public function init($options = '')
	{
		return $this->_init(array(), $options);
	}

	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
