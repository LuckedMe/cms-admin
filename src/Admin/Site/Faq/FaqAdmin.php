<?php

declare(strict_types=1);

namespace App\Admin\Site\Faq;

use App\Admin\Faq\FaqAdmin as BaseFaqAdmin;
use App\Entity\Faq\Faq;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\Form\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @method Faq|null getSubject()
 */
class FaqAdmin extends BaseFaqAdmin
{
    protected function configureFormFields(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('FAQ_ENTITY.SECTION.MAIN');
        $form->with($title, ['label' => $title]);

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

        $this->configureFormFieldActive(
            $form,
            'showTitle',
            'FAQ_ENTITY.LABEL.SHOW_TITLE',
            'FAQ_ENTITY.HELP.SHOW_TITLE'
        );

        $form->add(
            'items',
            CollectionType::class,
            [
                'required'     => false,
                'label'        => 'FAQ_ENTITY.LABEL.ITEMS',
                'by_reference' => false,
                'type_options' => [
                    // Prevents the "Delete" option from being displayed
                    'delete' => true,
                ],
            ],
            [
                'admin_code' => 'admin.site.faq,item.inline',
                'edit'       => 'inline',
                // 'inline'     => 'table',
            ],
        );

        $form->end();
    }
}
