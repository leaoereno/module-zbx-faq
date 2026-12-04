<?php declare(strict_types = 1);
namespace Modules\ZbxFaq\Actions;
use CController, CControllerResponseData;

class FaqAdminRunbookDelete extends CController {
    use FaqPermission;

    // CSRF habilitado: token gerado para 'zbx.faq.admin.runbook.delete' em FaqAdmin::doAction().

    protected function checkInput(): bool {
        return $this->validateInput(['runbook_tagid' => 'required|int32']);
    }

    protected function checkPermissions(): bool {
        return $this->isSuperAdmin();
    }

    protected function doAction(): void {
        $linkId = (int)$this->getInput('runbook_tagid');
        DBstart();
        $ok = true;
        try {
            DBexecute('DELETE FROM zbx_faq_runbook_tag WHERE runbook_tagid=' . $linkId);
        } catch (\Exception $e) { $ok = false; }
        DBend($ok);
        $this->setResponse(new CControllerResponseData([
            'main_block' => json_encode(['success' => $ok, 'error' => $ok ? null : 'Falha.'])
        ]));
    }
}
