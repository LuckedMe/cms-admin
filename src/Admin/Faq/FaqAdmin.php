<?php

declare(strict_types=1);

namespace App\Admin\Faq;

use App\Admin\AbstractAdmin;
use App\Admin\Traits\ConfigureFilterTrait;
use App\Admin\Traits\ConfigureListTrait;
use App\Entity\Faq\Faq;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @method Faq|null getSubject()
 */
class FaqAdmin extends AbstractAdmin
{
    use ConfigureFilterTrait;
    use ConfigureListTrait;

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues = [
            '_sort_order' => 'DESC',
            '_sort_by'    => 'priority',
        ];
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $this->configureFilterFieldTranslation($filter, 'adminTitle', 'FAQ_ENTITY.LABEL.ADMIN_TITLE');
        $this->configureFilterFieldTranslation($filter, 'title', 'FAQ_ENTITY.LABEL.TITLE');

        $this->configureFilterFieldActive($filter);
        $this->configureFilterFieldCreatedAtDateRange($filter);
        $this->configureFilterFieldUpdatedAtDateRange($filter);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $this->configureListFieldPosition($list);
        $this->configureListFieldText(
            $list,
            'adminTitle',
            'FAQ_ENTITY.LABEL.ADMIN_TITLE',
            ['identifier' => true, 'route' => ['name' => 'edit']],
        );

        $this->configureListFieldText(
            $list,
            'title',
            'FAQ_ENTITY.LABEL.TITLE',
            ['identifier' => true, 'route' => ['name' => 'edit']],
        );

        $this->configureListFieldActive($list);
        $this->configureListFieldChangedAt($list);
        $this->configureListFieldActions($list);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('FAQ_ENTITY.SECTION.MAIN');
        $form->with($title, ['label' => $title]);

        $form->add(
            'adminTitle',
            TextType::class,
            [
                'required'           => false,
                'label'              => 'FAQ_ENTITY.LABEL.ADMIN_TITLE',
                'help'               => 'FAQ_ENTITY.HELP.ADMIN_TITLE',
                'constraints'        => [],
                'translation_domain' => $this->getTranslationDomain(),
            ]
        );

        $form->add(
            'title',
            TextType::class,
            [
                'required'           => false,
                'label'              => 'FAQ_ENTITY.LABEL.TITLE',
                'help'               => 'FAQ_ENTITY.HELP.TITLE',
                'constraints'        => [],
                'translation_domain' => $this->getTranslationDomain(),
            ]
        );

        $form->end();
    }
}
