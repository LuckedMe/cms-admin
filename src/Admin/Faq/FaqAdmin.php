<?php

declare(strict_types=1);

namespace App\Admin\Faq;

use App\Admin\AbstractAdmin;
use App\Admin\Traits\ConfigureFilterTrait;
use App\Admin\Traits\ConfigureFormTrait;
use App\Admin\Traits\ConfigureListTrait;
use App\Entity\Faq\Faq;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @method Faq|null getSubject()
 */
class FaqAdmin extends AbstractAdmin
{
    use ConfigureFilterTrait;
    use ConfigureListTrait;
    use ConfigureFormTrait;

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues = [
            '_sort_order' => 'DESC',
            '_sort_by'    => 'priority',
        ];
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $this->configureFilterFieldTranslation($filter, 'title', 'FAQ_ENTITY.LABEL.TITLE');

        $this->configureFilterFieldActive($filter, 'showTitle', 'FAQ_ENTITY.LABEL.SHOW_TITLE');
        $this->configureFilterFieldActive($filter);
        $this->configureFilterFieldCreatedAtDateRange($filter);
        $this->configureFilterFieldUpdatedAtDateRange($filter);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $this->configureListFieldPosition($list);
        $this->configureListFieldText($list, 'systemKey', 'FAQ_ENTITY.LABEL.SYSTEM_KEY');

        $this->configureListFieldText(
            $list,
            'title',
            'FAQ_ENTITY.LABEL.TITLE',
            ['identifier' => true, 'route' => ['name' => 'edit']],
        );

        $this->configureListFieldActive($list, 'showTitle', 'FAQ_ENTITY.LABEL.SHOW_TITLE');
        $this->configureListFieldActive($list);
        $this->configureListFieldChangedAt($list);
        $this->configureListFieldActions($list);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('FAQ_ENTITY.SECTION.MAIN');
        $form->with($title, ['label' => $title]);

        $this->configureFormFieldText(
            $form,
            'systemKey',
            'FAQ_ENTITY.LABEL.SYSTEM_KEY',
            'FAQ_ENTITY.HELP.SYSTEM_KEY',
            // not marked as required in the browser, but an empty key is rejected by the server
            required: false,
            options: ['constraints' => [new NotBlank()]],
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
