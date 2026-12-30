<?php
// SPDX-License-Identifier: GPL-3.0-or-later
class ActionsDraftCustomer
{
	public $resprints = '';
	public $results = array();
	public $errors = array();

	private function allowed($invoice, $user)
	{
		return isModEnabled('draftcustomer') && $invoice instanceof Facture && $invoice->id > 0
			&& !$user->socid && $user->hasRight('draftcustomer', 'invoice', 'change')
			&& $user->hasRight('facture', 'lire') && $user->hasRight('facture', 'creer')
			&& $invoice->status == Facture::STATUS_DRAFT && $invoice->type == Facture::TYPE_STANDARD
			&& empty($invoice->fk_project);
	}

	public function formDolBanner($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $langs;
		$this->resprints = '';
		if ($this->allowed($object, $user) && $action !== 'editdraftcustomer') {
			$langs->load('draftcustomer@draftcustomer');
			$url = DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $object->id).'&amp;action=editdraftcustomer&amp;token='.newToken();
			$this->resprints = '<div class="refidno"><a class="editfielda" href="'.$url.'">'.img_edit($langs->trans('ChangeDraftCustomer')).' '.$langs->trans('ChangeDraftCustomer').'</a></div>';
		}
		return 0;
	}

	public function tabContentViewInvoice($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $langs, $db;
		$this->resprints = '';
		if ($action !== 'editdraftcustomer' || !$this->allowed($object, $user)) {
			return 0;
		}
		$langs->load('draftcustomer@draftcustomer');
		$form = new Form($db);
		print '<form method="post" action="'.DOL_URL_ROOT.'/compta/facture/card.php" class="fichecenter">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="setdraftcustomer">';
		print '<input type="hidden" name="facid" value="'.((int) $object->id).'">';
		print '<input type="hidden" name="previouscustomerid" value="'.((int) $object->socid).'">';
		print '<div class="titre">'.$langs->trans('ChangeDraftCustomer').'</div>';
		print $form->select_company(0, 'newcustomerid', '(s.client:IN:1,3) AND (s.status:=:1) AND (s.rowid:!=:'.((int) $object->socid).')', 1);
		print '<p><label><input type="checkbox" name="confirmcustomer" value="1" required> '.$langs->trans('ConfirmDraftCustomerChange').'</label></p>';
		print '<button class="button" type="submit">'.$langs->trans('Save').'</button>';
		print '<a class="button button-cancel" href="'.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $object->id).'">'.$langs->trans('Cancel').'</a>';
		print '</form>';
		return 0;
	}

	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $langs;
		if ($action !== 'setdraftcustomer') {
			return 0;
		}
		$langs->load('draftcustomer@draftcustomer');
		if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->allowed($object, $user) || !GETPOSTINT('confirmcustomer', 2)) {
			accessforbidden();
		}
		$result = $this->changeDraftCustomer($object, $user, GETPOSTINT('newcustomerid', 2), GETPOSTINT('previouscustomerid', 2));
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			setEventMessages($langs->trans('DraftCustomerChanged'), null, 'mesgs');
			if ($result == 2) {
				setEventMessages($langs->trans('DraftCustomerPdfNotRebuilt'), null, 'warnings');
			}
		}
		header('Location: '.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $object->id));
		exit;
	}

	/**
	 * Change the customer of a standalone draft without repricing its lines.
	 *
	 * @param Facture $invoice Invoice to update
	 * @param User $user Acting user
	 * @param int $customerId New customer
	 * @param int $expectedCustomerId Customer shown when opening the form
	 * @return int 1 on success, 2 if the customer changed but the provisional PDF was not rebuilt, negative on failure
	 */
	public function changeDraftCustomer(Facture $invoice, User $user, $customerId, $expectedCustomerId)
	{
		global $conf, $langs;

		$invoice->error = $langs->trans('DraftCustomerChangeDenied');
		if (!$this->allowed($invoice, $user)
			|| $customerId <= 0 || $expectedCustomerId <= 0 || $customerId == $expectedCustomerId
			|| !restrictedArea($user, 'facture', $invoice->id, '', '', 'fk_soc', 'rowid', 1, 1)
			|| !restrictedArea($user, 'societe', $customerId, '&societe', '', 'fk_soc', 'rowid', 0, 1)) {
			return -1;
		}

		$db = $invoice->db;
		$db->begin();
		$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'facture WHERE rowid = '.((int) $invoice->id);
		$sql .= ' AND entity = '.((int) $conf->entity).' AND fk_soc = '.((int) $expectedCustomerId);
		$sql .= ' AND fk_statut = '.Facture::STATUS_DRAFT.' AND type = '.Facture::TYPE_STANDARD;
		$sql .= ' AND paye = 0 AND date_valid IS NULL AND COALESCE(fk_projet, 0) = 0';
		$sql .= ' AND COALESCE(fk_facture_source, 0) = 0 AND COALESCE(fk_fac_rec_source, 0) = 0';
		$sql .= ' AND COALESCE(situation_cycle_ref, 0) = 0 FOR UPDATE';
		$res = $db->query($sql);
		if (!$res || !$db->num_rows($res) || $invoice->fetch($invoice->id) <= 0) {
			$db->rollback();
			return -1;
		}

		$target = new Societe($db);
		if ($target->fetch($customerId) <= 0 || !$target->status || !in_array($target->client, array(1, 3))) {
			$db->rollback();
			return -1;
		}

		$id = (int) $invoice->id;
		$prefix = MAIN_DB_PREFIX;
		// The provisional PDF generated by Dolibarr is not a user document: it is rebuilt after the change.
		$ref = dol_sanitizeFileName($invoice->ref);
		$provisional = (bool) preg_match('/^\(?PROV/i', $invoice->ref);
		$generated = '';
		if ($provisional) {
			$generated = " AND NOT (filename = '".$db->escape($ref.'.pdf')."' AND filepath = '".$db->escape('facture/'.$ref)."' AND COALESCE(gen_or_uploaded, '') <> 'uploaded')";
		}
		$checks = array(
			"paiement_facture WHERE fk_facture = ".$id,
			"societe_remise_except WHERE fk_facture = ".$id." OR fk_facture_source = ".$id,
			"facturedet WHERE fk_facture = ".$id." AND fk_remise_except > 0",
			"facture WHERE fk_facture_source = ".$id,
			"element_element WHERE (sourcetype = 'facture' AND fk_source = ".$id.") OR (targettype = 'facture' AND fk_target = ".$id.")",
			"element_contact ec JOIN ".$prefix."c_type_contact tc ON tc.rowid = ec.fk_c_type_contact WHERE tc.element = 'facture' AND tc.source = 'external' AND ec.element_id = ".$id,
			"ecm_files WHERE src_object_type = 'facture' AND src_object_id = ".$id.$generated,
		);
		foreach ($checks as $check) {
			$res = $db->query('SELECT 1 FROM '.$prefix.$check.$db->plimit(1));
			if (!$res || $db->num_rows($res)) {
				$invoice->error = $res ? $langs->trans('DraftCustomerChangeLinked') : $db->lasterror();
				$db->rollback();
				return -1;
			}
		}

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$dir = $conf->facture->multidir_output[$invoice->entity].'/'.$ref;
		$pdf = $dir.'/'.$ref.'.pdf';
		if (is_dir($dir) && (!is_readable($dir) || $this->hasOtherFiles($dir, $provisional ? $ref : ''))) {
			$invoice->error = $langs->trans('DraftCustomerChangeLinked');
			$db->rollback();
			return -1;
		}
		$hadpdf = is_file($pdf);

		$before = dol_clone($invoice, 1);
		$sql = 'UPDATE '.$prefix.'facture SET fk_soc = '.((int) $customerId).', ref_client = NULL, fk_thirdparty_rib_id = NULL';
		$sql .= ', fk_user_modif = '.((int) $user->id).' WHERE rowid = '.$id.' AND fk_statut = '.Facture::STATUS_DRAFT;
		$sql .= ' AND fk_soc = '.((int) $expectedCustomerId);
		$res = $db->query($sql);
		if (!$res || $db->affected_rows($res) != 1 || $invoice->fetch($id) <= 0) {
			$db->rollback();
			return -1;
		}
		$invoice->oldcopy = $before;
		$invoice->thirdparty = $target;
		$invoice->error = '';
		if ($invoice->call_trigger('BILL_MODIFY', $user) < 0) {
			$db->rollback();
			$invoice->fetch($id);
			unset($invoice->thirdparty);
			return -1;
		}
		$db->commit();

		if ($hadpdf && !$this->rebuildPdf($invoice, $target, $pdf)) {
			return 2;
		}
		return 1;
	}

	/**
	 * Tell whether the invoice directory holds anything else than its own provisional PDF and previews.
	 *
	 * @param string $dir Invoice directory
	 * @param string $ref Sanitized provisional reference, or empty string to refuse every file
	 * @return bool True if another file exists
	 */
	private function hasOtherFiles($dir, $ref)
	{
		foreach (dol_dir_list($dir, 'files', 1) as $file) {
			$own = $ref !== '' && dirname($file['fullname']) === $dir
				&& preg_match('/^'.preg_quote($ref, '/').'\.pdf(_preview.*\.png)?$/D', $file['name']);
			if (!$own) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove the PDF issued for the previous customer, then build it again for the new one.
	 *
	 * @param Facture $invoice Updated invoice
	 * @param Societe $target New customer
	 * @param string $pdf Full path of the provisional PDF
	 * @return bool True if the new PDF exists
	 */
	private function rebuildPdf(Facture $invoice, Societe $target, $pdf)
	{
		global $conf, $langs;

		dol_delete_preview($invoice);
		if (!dol_delete_file($pdf, 1, 0, 0, $invoice)) {
			return false;
		}
		$outputlangs = $langs;
		if (getDolGlobalInt('MAIN_MULTILANGS') && !empty($target->default_lang)) {
			$outputlangs = new Translate('', $conf);
			$outputlangs->setDefaultLang($target->default_lang);
		}
		$result = $invoice->generateDocument($invoice->model_pdf, $outputlangs);
		$invoice->error = '';
		$invoice->errors = array();
		clearstatcache();
		return $result > 0 && is_file($pdf);
	}

}

