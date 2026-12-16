<?php

declare(strict_types=1);

namespace App\Admin\Faq;

use App\Admin\AbstractAdmin;
use App\Admin\Traits\ConfigureFilterTrait;
use App\Admin\Traits\ConfigureListTrait;
use App\Entity\Faq\FaqItem;
use FOS\CKEditorBundle\Form\Type\CKEditorType;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @method FaqItem|null getSubject()
 */
class FaqItemAdmin extends AbstractAdmin
{
    use ConfigureFilterTrait;
    use ConfigureListTrait;

    protected const int CK_EDITOR_FAQ_ITEM_HEIGHT = 100;

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues = [
            '_sort_order' => 'DESC',
            '_sort_by'    => 'priority',
        ];
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $this->configureFilterFieldTranslation($filter, 'title', 'FAQ_ITEM_ENTITY.LABEL.TITLE');
        $this->configureFilterFieldTranslation($filter, 'content', 'FAQ_ITEM_ENTITY.LABEL.CONTENT');

        $this->configureFilterFieldActive($filter);
        $this->configureFilterFieldCreatedAtDateRange($filter);
        $this->configureFilterFieldUpdatedAtDateRange($filter);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $this->configureListFieldPosition($list);
        $this->configureListFieldText($list, 'title', 'FAQ_ITEM_ENTITY.LABEL.TITLE');

        $this->configureListFieldActive($list);
        $this->configureListFieldChangedAt($list);
        $this->configureListFieldActions($list);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('FAQ_ITEM_ENTITY.SECTION.MAIN');
        $form->with($title, ['label' => $title]);

        $form->add(
            'title',
            TextType::class,
            [
                'required'           => false,
                'label'              => 'FAQ_ITEM_ENTITY.LABEL.TITLE',
                'help'               => 'FAQ_ITEM_ENTITY.HELP.TITLE',
                'constraints'        => [],
                'translation_domain' => $this->getTranslationDomain(),
            ]
        );

        $form->add(
            'content',
            CKEditorType::class,
            [
                'required'    => false,
                'label'       => 'FAQ_ITEM_ENTITY.LABEL.CONTENT',
                'help'        => 'FAQ_ITEM_ENTITY.HELP.CONTENT',
                'config_name' => self::CK_EDITOR_BASE_CONFIG,
                'trim'        => true,
                'config'      => ['height' => self::CK_EDITOR_FAQ_ITEM_HEIGHT],
            ],
        );

        $form->end();
    }
}
