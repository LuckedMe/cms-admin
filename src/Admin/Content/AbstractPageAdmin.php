<?php

declare(strict_types=1);

namespace App\Admin\Content;

use App\Admin\AbstractAdmin;
use App\Admin\Traits\ConfigureAdminFullTrait;
use App\Entity\Page\AbstractPage;
use App\Repository\Page\AbstractPageRepository;
use FM\ElfinderBundle\Form\Type\ElFinderType;
use FOS\CKEditorBundle\Form\Type\CKEditorType;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Form\Type\ChoiceFieldMaskType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * @method AbstractPage|null getSubject()
 */
class AbstractPageAdmin extends AbstractAdmin
{
    use ConfigureAdminFullTrait;

    protected AbstractPageRepository $pageRepository;

    protected const array SITEMAP_PRIORITY_CHOICES = [
        '0.1' => 0.1,
        '0.2' => 0.2,
        '0.3' => 0.3,
        '0.4' => 0.4,
        '0.5' => 0.5,
        '0.6' => 0.6,
        '0.7' => 0.7,
        '0.8' => 0.8,
        '0.9' => 0.9,
        '1.0' => 1.0,
    ];

    protected const array SITEMAP_CHANGE_FREQUENCY_CHOICES = [
        'FREQUENCY.CHOICE.ALWAYS'  => 'always',
        'FREQUENCY.CHOICE.HOURLY'  => 'hourly',
        'FREQUENCY.CHOICE.DAILY'   => 'daily',
        'FREQUENCY.CHOICE.WEEKLY'  => 'weekly',
        'FREQUENCY.CHOICE.MONTHLY' => 'monthly',
        'FREQUENCY.CHOICE.YEARLY'  => 'yearly',
        'FREQUENCY.CHOICE.NEVER'   => 'never',
    ];

    #[Required]
    public function initDependencies(
        AbstractPageRepository $pageRepository,
    ): void {
        $this->pageRepository = $pageRepository;
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues = [
            '_sort_order' => 'ASC',
            '_sort_by'    => 'slug',
        ];
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $this->configureFilterFieldText($filter, 'slug', 'PAGE_ENTITY.LABEL.SLUG');
        $this->configureFilterFieldTranslation($filter, 'title', 'PAGE_ENTITY.LABEL.TITLE');
        $this->configureFilterFieldTranslation($filter, 'subTitle', 'PAGE_ENTITY.LABEL.SUB_TITLE');
        $this->configureFilterFieldTranslation($filter, 'description', 'PAGE_ENTITY.LABEL.DESCRIPTION');
        $this->configureFilterFieldTranslation($filter, 'content', 'PAGE_ENTITY.LABEL.CONTENT');
        $this->configureFilterFieldTranslation($filter, 'subContent', 'PAGE_ENTITY.LABEL.SUB_CONTENT');

        $this->configureFilterFieldActive($filter);
        $this->configureFilterFieldCreatedAtDateRange($filter);
        $this->configureFilterFieldUpdatedAtDateRange($filter);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $this->configureListFieldText(
            $list,
            'slug',
            'PAGE_ENTITY.LABEL.SLUG'
        );

        $this->configureListFieldText(
            $list,
            'title',
            'PAGE_ENTITY.LABEL.TITLE',
            ['identifier' => true, 'route' => ['name' => 'edit']],
        );

        $this->configureListFieldActive(
            list: $list,
            options: ['template' => 'admin/CRUD/page/list__active.html.twig'],
        );

        $this->configureListFieldChangedAt($list);
        $this->configureListFieldActions($list);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $this->configureFormSectionContent($form);
        $this->configureFormSectionSettings($form);
        $this->configureFormSectionSitemap($form);
        $this->configureFormSectionSeo($form);
        $this->configureFormSectionCodeBlock($form);
    }

    protected function configureFormSectionContent(FormMapper $form): void
    {
        $page           = $this->getSubject();
        $slugIsReadonly = $page && $page->isHomepage();

        $title = $this->transLocaleTitle('PAGE_ENTITY.SECTION.CONTENT');
        $form->with($title, ['label' => $title, 'class' => 'col-md-9']);

        $form->add(
            'slug',
            TextType::class,
            [
                'required'    => false,
                'label'       => 'PAGE_ENTITY.LABEL.SLUG',
                'attr'        => ['readonly' => $slugIsReadonly],
                'constraints' => [
                    new NotBlank(),
                    new Callback([$this, 'validateUniqueSlug']),
                ],
            ],
        );

        $form->add(
            'title',
            TextType::class,
            [
                'required' => false,
                'label'    => 'PAGE_ENTITY.LABEL.TITLE',
                'help'     => 'PAGE_ENTITY.HELP.TITLE',
            ],
        );

        $form->add(
            'subTitle',
            TextType::class,
            [
                'required' => false,
                'label'    => 'PAGE_ENTITY.LABEL.SUB_TITLE',
                'help'     => 'PAGE_ENTITY.HELP.SUB_TITLE',
            ],
        );

        $form->add(
            'description',
            CKEditorType::class,
            [
                'required'    => false,
                'label'       => 'PAGE_ENTITY.LABEL.DESCRIPTION',
                'help'        => 'PAGE_ENTITY.HELP.DESCRIPTION',
                'config_name' => self::CK_EDITOR_CMS_CONFIG,
                'trim'        => true,
                'config'      => ['height' => self::CK_EDITOR_HEIGHT_DESCRIPTION],
            ],
        );

        $form->add(
            'content',
            CKEditorType::class,
            [
                'required'    => false,
                'label'       => 'PAGE_ENTITY.LABEL.CONTENT',
                'help'        => 'PAGE_ENTITY.HELP.CONTENT',
                'config_name' => self::CK_EDITOR_CMS_CONFIG,
                'trim'        => true,
                'config'      => ['height' => self::CK_EDITOR_HEIGHT_CONTENT],
            ],
        );

        $form->add(
            'subContent',
            CKEditorType::class,
            [
                'required'    => false,
                'label'       => 'PAGE_ENTITY.LABEL.SUB_CONTENT',
                'help'        => 'PAGE_ENTITY.HELP.SUB_CONTENT',
                'config_name' => self::CK_EDITOR_CMS_CONFIG,
                'trim'        => true,
                'config'      => ['height' => self::CK_EDITOR_HEIGHT_SUB_CONTENT],
            ],
        );

        $form->end();
    }

    protected function configureFormSectionSeo(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('PAGE_ENTITY.SECTION.SEO');
        $form->with($title, ['label' => $title, 'class' => 'col-md-9']);

        $form->add(
            'metaTitle',
            TextType::class,
            [
                'required' => false,
                'label'    => 'META.LABEL.META_TITLE',
                'help'     => 'META.HELP.META_TITLE',
            ],
        );

        $form->add(
            'metaDescription',
            TextType::class,
            [
                'required' => false,
                'label'    => 'META.LABEL.META_DESCRIPTION',
                'help'     => 'META.HELP.META_DESCRIPTION',
            ],
        );

        $form->add(
            'metaKeywords',
            TextType::class,
            [
                'required' => false,
                'label'    => 'META.LABEL.META_KEYWORDS',
                'help'     => 'META.HELP.META_KEYWORDS',
            ],
        );

        $form->add(
            'ogTitle',
            TextType::class,
            [
                'required' => false,
                'label'    => 'META.LABEL.OG_TITLE',
                'help'     => 'META.HELP.OG_TITLE',
            ],
        );

        $form->add(
            'ogDescription',
            TextType::class,
            [
                'required' => false,
                'label'    => 'META.LABEL.OG_DESCRIPTION',
                'help'     => 'META.HELP.OG_DESCRIPTION',
            ],
        );

        $form->add(
            'ogImage',
            ElFinderType::class,
            [
                'required'           => false,
                'label'              => 'META.LABEL.OG_IMAGE',
                'help'               => 'META.HELP.OG_IMAGE',
                'instance'           => 'form',
                'attr'               => ['class' => 'form-control'],
                'enable'             => true,
                'translation_domain' => $this->getTranslationDomain(),
            ],
        );
        $form->end();
    }

    protected function configureFormSectionSettings(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('PAGE_ENTITY.SECTION.SETTINGS');
        $form->with($title, ['label' => $title, 'class' => 'col-md-3']);

        $this->configureFormFieldActive($form);

        $form->add(
            'redirect',
            TextType::class,
            [
                'required'    => false,
                'label'       => 'PAGE_ENTITY.LABEL.REDIRECT',
                'help'        => 'PAGE_ENTITY.HELP.REDIRECT',
                'constraints' => [new Url()],
            ],
        );

        $isReadonly = $this->getSubject() && $this->getSubject()->isHomepage();

        if ($isReadonly) {
            $form->get('active')->setDisabled(true);
            $form->get('redirect')->setDisabled(true);
        }

        $form->end();
    }

    protected function configureFormSectionSitemap(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('PAGE_ENTITY.SECTION.INDEXING');
        $form->with($title, ['label' => $title, 'class' => 'col-md-3']);

        $form->add(
            'indexed',
            ChoiceFieldMaskType::class,
            [
                'required'           => true,
                'label'              => 'PAGE_ENTITY.LABEL.INDEXED',
                'choices'            => self::$choicesYesNo,
                'translation_domain' => $this->getTranslationDomain(),
                'map'                => [
                    1 => ['sitemapChangeFrequency', 'sitemapPriority'],
                    0 => [],
                ],
            ],
        );

        $form
            ->add(
                'sitemapChangeFrequency',
                ChoiceType::class,
                [
                    'required'           => true,
                    'label'              => 'PAGE_ENTITY.LABEL.CHANGE_FREQUENCY',
                    'choices'            => self::SITEMAP_CHANGE_FREQUENCY_CHOICES,
                    'translation_domain' => $this->getTranslationDomain(),
                ],
            )
            ->add(
                'sitemapPriority',
                ChoiceType::class,
                [
                    'required'           => true,
                    'label'              => 'PAGE_ENTITY.LABEL.PRIORITY',
                    'choices'            => self::SITEMAP_PRIORITY_CHOICES,
                    'translation_domain' => $this->getTranslationDomain(),
                ],
            );

        $form->end();
    }

    protected function configureFormSectionCodeBlock(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('PAGE_ENTITY.SECTION.CODE_BLOCK');
        $form->with($title, ['label' => $title, 'class' => 'col-md-9']);

        $this->configureFormFieldTextarea(
            $form,
            'codeBlock',
            'PAGE_ENTITY.LABEL.CODE_BLOCK',
            'PAGE_ENTITY.HELP.CODE_BLOCK',
            false,
            self::CODE_BLOCK_ROWS,
            ['attr' => ['class' => self::CLASS_TOGGLE_EXPANDED_ON]],
        );

        $form->end();
    }

    public function validateUniqueSlug(?string $value, ExecutionContextInterface $context): void
    {
        if ($value === null) {
            return;
        }

        $siteId = $this->getSubject()?->getSite()?->getId();
        $page   = $siteId ? $this->pageRepository->findOneBySiteIdAndSlug($siteId, $value) : null;

        if ($page !== null
            && $this->getSubject() !== null
            && $page->getId() !== $this->getSubject()->getId()
        ) {
            $context
                ->buildViolation('PAGE_ENTITY.ERROR.SLUG_TAKEN')
                ->setParameter('%SLUG%', $value)
                ->setTranslationDomain($this->getTranslationDomain())
                ->atPath('slug')->addViolation();
        }
    }
}
