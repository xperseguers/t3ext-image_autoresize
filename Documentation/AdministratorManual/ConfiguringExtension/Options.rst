.. include:: ../../Includes.rst.txt
.. _options:

Options
-------

General options are configured with the first tab of the configuration panel:

.. figure:: ../../Images/general-options.png
   :alt: Overview of the general options panel


.. _options-automatic-orientiation:

Automatic orientation
^^^^^^^^^^^^^^^^^^^^^

If this checkbox is ticked, TYPO3 will try to automatically rotate the picture.
Many newer digital cameras (both dSLR and Point & Shoot digicams) have a
built-in orientation sensor. Virtually all Canon and Nikon digital cameras have
an orientation sensor. The output of this sensor is used to set the EXIF
orientation flag in the image file's metadata to reflect the positioning of the
camera with respect to the ground. Canon calls their sensor the "Intelligent
Orientation" sensor. It is presumably a 2-axis tilt sensor, allowing 4 possible
orientations to be detected (shown in the diagram below):

.. figure:: ../../Images/exif-orientation.png
   :alt: Orientations as stored in EXIF

   Description and diagram adapted from
   https://www.impulseadventure.com/photo/exif-orientation.html

.. note::

   You find sample images in all orientations on
   https://github.com/recurser/exif-orientation-examples


.. _options-keep-profile-metadata:

Keep profile and metadata
^^^^^^^^^^^^^^^^^^^^^^^^^

Normally color profile and metadata information such as EXIF, IPTC and XMP are
removed from the picture during the resize process. This option lets you keep
them. Example of such information is shown below:

.. figure:: ../../Images/metadata.png
   :alt: Metadata of a picture
   :width: 711


.. _options-resize-alpha-png:

Resize PNG files with alpha channel
^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^

By default PNG files which contain an alpha channel or a transparent color will
not be resized because they are very likely to loose their transparency. If
ticked, this checkbox will force all PNG files to be resized (if they meet the
conditions of course).


.. _options-skip-c2pa:

Skip images with Content Credentials (C2PA)
^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^

Images may carry a C2PA manifest, also known as "Content Credentials". It is a
signed record of the origin of the image, written for instance by AI image
generators or by cameras and phones that sign their pictures.

Resizing or converting such an image always removes the manifest: the image
processor does not copy it, and since the manifest contains a hash of the image
data, it would not validate anymore after re-encoding anyway. This is also true
when :ref:`options-keep-profile-metadata` is ticked.

If ticked, PNG, JPEG, TIFF and WebP files carrying a C2PA manifest are left
untouched and the user is notified. The option is not ticked by default.

Only the presence of a manifest is checked. A skipped image therefore keeps its
original dimensions and file size, however large it is.

A skipped image is not converted either: with the default conversion mapping
``tif => jpg``, a TIFF file carrying a manifest stays a TIFF file, a format that
most browsers cannot display.


.. _options-type-conversion-mapping:

Image type conversion mapping
^^^^^^^^^^^^^^^^^^^^^^^^^^^^^

The mapping lets you automatically convert images from one format to another one
during the resize processing. This is typically useful to convert non-Web
formats (e.g., bmp and tif/tiff) to jpg or png.
