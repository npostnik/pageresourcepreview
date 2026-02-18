<?php

namespace Npostnik\Pageresourcepreview\EventListener;

use Clickstorm\CsSeo\Utility\GlobalsUtility;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

class PageResourcePreviewListener
{
    protected string $resourcesPath = 'EXT:pageresourcepreview/Resources/';

    protected int $currentPageUid = 0;

    protected array $pageInfo = [];

    protected ModuleData $moduleData;

    protected int $currentSysLanguageUid = 0;

    public function __construct(
        private readonly ViewFactoryInterface $viewFactory,
        private readonly PageRenderer $pageRenderer,
        private readonly ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        $this->currentPageUid = (int)($event->getRequest()->getQueryParams()['id'] ?? 0);
        $this->moduleData = $event->getRequest()->getAttribute('moduleData');

        $this->initPageInfo();

        if($this->pageInfo['media'] === 0) {
            return;
        }

        $displayHiddenMedia = (boolean)$this->extensionConfiguration
            ->get('pageresourcepreview', 'displayHiddenMedia');

        $maxHeight = (int)$this->extensionConfiguration->get('pageresourcepreview', 'maxHeight');
        if($maxHeight == 0) {
            $maxHeight = 200;
        }

        $this->loadCss();
        $view = $this->initializeView();

        $fileRepository = GeneralUtility::makeInstance(FileRepository::class);
        $fileObjects = $fileRepository->findByRelation('pages', 'media', $this->currentPageUid);

        $view->assign('files', $fileObjects);
        $view->assign('displayHiddenMedia', $displayHiddenMedia);
        $view->assign('maxHeight', $maxHeight);

        $content = $view->render('PageMedia.html');

        $event->addHeaderContent($content);
    }

    protected function initPageInfo(): void
    {
        $this->pageInfo = BackendUtility::readPageAccess($this->currentPageUid,
            GlobalsUtility::getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW));
        $this->currentSysLanguageUid = (int)$this->moduleData->get('language');

        if ($this->currentSysLanguageUid) {
            $localizedPageInfo = BackendUtility::getRecordLocalization(
                'pages',
                $this->currentPageUid,
                $this->currentSysLanguageUid
            );
            if (isset($localizedPageInfo[0])) {
                $this->currentPageUid = $localizedPageInfo[0]['uid'];
                $this->pageInfo = $localizedPageInfo[0];
            }
        }
    }

    protected function initializeView(): ViewInterface
    {
        $layoutPaths = [$this->resourcesPath . 'Private/Layouts/'];
        $templatePaths = [$this->resourcesPath . 'Private/Templates/'];
        $partialPaths = [$this->resourcesPath . 'Private/Partials/'];

        // load partial paths info from typoscript
        $viewFactoryData = new ViewFactoryData(
            templateRootPaths: $templatePaths,
            partialRootPaths: $partialPaths,
            layoutRootPaths: $layoutPaths,
            request: GlobalsUtility::getTYPO3Request(),
        );

        return $this->viewFactory->create($viewFactoryData);
    }

    protected function loadCss(): void
    {
        $baseUrl = $this->resourcesPath . 'Public/Css/';

        $this->pageRenderer->addCssFile($baseUrl . 'PageMedia.css', 'stylesheet', 'all');
    }
}
